<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\AttendanceDay;
use App\Models\LeaveRequest;
use App\Models\Shift;
use App\Models\ShiftSwap;
use App\Models\TimeCorrection;
use App\Models\UnscheduledShift;
use App\Models\User;
use App\Notifications\HrNotification;
use App\Services\AttendanceService;
use App\Services\LeaveService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ApprovalController extends Controller
{
    public function __construct(private LeaveService $leave, private AttendanceService $attendance) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $teamIds = User::query()->managedBy($user)->whereKeyNot($user->id)->pluck('id');

        $leaveRequests = LeaveRequest::query()
            ->with('user.department', 'leaveType')
            ->whereIn('user_id', $teamIds)
            ->where('status', 'pending')
            ->orderBy('start_date')
            ->get()
            ->filter(fn (LeaveRequest $request) => $user->canManage($request->user));

        $overlaps = $leaveRequests->mapWithKeys(fn (LeaveRequest $leave) => [
            $leave->id => LeaveRequest::query()
                ->with('user:id,name')
                ->whereKeyNot($leave->id)
                ->where('status', 'approved')
                ->whereHas('user', fn ($query) => $query->where('department_id', $leave->user->department_id))
                ->overlapping($leave->start_date->toDateString(), $leave->end_date->toDateString())
                ->get()
                ->pluck('user.name'),
        ]);

        return view('approvals.index', [
            'leaveRequests' => $leaveRequests,
            'overlaps' => $overlaps,
            'balances' => $leaveRequests->mapWithKeys(fn (LeaveRequest $leave) => [$leave->id => $leave->leaveType->isLimited() ? $this->leave->balanceFor($leave->user, $leave->leaveType, $leave->start_date->year)->remaining() : null]),
            'corrections' => TimeCorrection::query()->with('user', 'attendanceDay')->whereIn('user_id', $teamIds)->where('status', 'pending')->oldest()->get(),
            'swaps' => $user->canManageShifts()
                ? ShiftSwap::query()->with('shift', 'requester', 'targetUser')->whereIn('requester_id', $teamIds)->where('status', 'pending')->oldest()->get()
                : collect(),
            'unscheduledShifts' => UnscheduledShift::query()->with('user')->awaitingDecisionBy($user)->oldest('started_at')->get(),
            'recent' => LeaveRequest::query()->with('user:id,name', 'leaveType:id,name')->whereIn('user_id', $teamIds)->whereIn('status', ['approved', 'rejected'])->latest('decided_at')->limit(8)->get(),
        ]);
    }

    public function decideLeave(Request $request, LeaveRequest $leave): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,reject'], 'note' => ['nullable', 'string', 'max:500']]);

        if ($data['decision'] === 'approve') {
            $this->leave->approve($leave, $request->user(), $data['note'] ?? null);

            return back()->with('success', "Approved {$leave->user->name}'s leave.");
        }

        $this->leave->reject($leave, $request->user(), $data['note'] ?? null);

        return back()->with('success', "Rejected {$leave->user->name}'s leave.");
    }

    public function decideCorrection(Request $request, TimeCorrection $correction): RedirectResponse
    {
        abort_unless($request->user()->canManage($correction->user), 403);
        $data = $request->validate(['decision' => ['required', 'in:approve,reject'], 'note' => ['nullable', 'string', 'max:500']]);

        if ($correction->status !== 'pending') {
            throw ValidationException::withMessages(['correction' => 'This correction was already decided.']);
        }

        if ($data['decision'] === 'approve' && ! AttendanceDay::isEditableDate($correction->work_date)) {
            throw ValidationException::withMessages(['correction' => 'Days older than '.AttendanceDay::EDITABLE_DAYS.' days are locked. This correction can only be rejected.']);
        }

        DB::transaction(function () use ($correction, $data, $request) {
            if ($data['decision'] === 'approve') {
                $date = $correction->work_date->toDateString();
                $day = AttendanceDay::query()->where('user_id', $correction->user_id)->whereDate('work_date', $date)->firstOr(
                    fn () => new AttendanceDay(['user_id' => $correction->user_id, 'work_date' => $date]),
                );

                if ($correction->requested_clock_in) {
                    $day->clock_in_at = CarbonImmutable::parse("{$date} {$correction->requested_clock_in}");
                }
                if ($correction->requested_clock_out) {
                    $day->clock_out_at = CarbonImmutable::parse("{$date} {$correction->requested_clock_out}");
                }
                if ($correction->requested_break_minutes !== null) {
                    $day->break_seconds = $correction->requested_break_minutes * 60;
                }

                $day->auto_closed = false;
                $day->save();
                $this->attendance->recalculate($day);
                $correction->attendance_day_id = $day->id;
            }

            $correction->fill([
                'status' => $data['decision'] === 'approve' ? 'approved' : 'rejected',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_note' => $data['note'] ?? null,
            ])->save();
        });

        ActivityLog::record("timecard.correction_{$correction->status}", $correction);
        $correction->user->notify(new HrNotification("Timecard correction {$correction->status}", "Your correction for {$correction->work_date->format('M j')} was {$correction->status}.", route('attendance.index'), 'clock'));

        return back()->with('success', "Correction {$correction->status}.");
    }

    public function decideSwap(Request $request, ShiftSwap $swap): RedirectResponse
    {
        abort_unless($request->user()->canManageShifts() && $request->user()->canManage($swap->requester), 403);
        $data = $request->validate(['decision' => ['required', 'in:approve,reject']]);

        if ($swap->status !== 'pending') {
            throw ValidationException::withMessages(['swap' => 'This request was already decided.']);
        }

        DB::transaction(function () use ($swap, $data, $request) {
            if ($data['decision'] === 'approve') {
                $newOwner = match ($swap->type) {
                    'claim' => $swap->requester_id,
                    'swap' => $swap->target_user_id,
                    default => null,
                };

                if ($swap->shift->starts_at->isPast()) {
                    throw ValidationException::withMessages(['swap' => 'This shift has already started, so it can no longer be moved. Reject the request instead.']);
                }

                if ($swap->type === 'claim' && $swap->shift->user_id !== null) {
                    throw ValidationException::withMessages(['swap' => 'This open shift has already been filled.']);
                }

                if ($swap->type === 'change') {
                    $clash = Shift::query()->where('user_id', $swap->shift->user_id)->whereKeyNot($swap->shift_id)
                        ->where('starts_at', '<', $swap->requested_ends_at)->where('ends_at', '>', $swap->requested_starts_at)->exists();

                    if ($clash || $swap->requested_starts_at->isPast()) {
                        throw ValidationException::withMessages(['swap' => $clash ? 'The new times overlap another shift for this person.' : 'The requested start time has already passed.']);
                    }

                    $swap->shift->update(['starts_at' => $swap->requested_starts_at, 'ends_at' => $swap->requested_ends_at]);
                } else {
                    $swap->shift->update(['user_id' => $newOwner]);
                }

                if ($swap->type === 'claim') {
                    ShiftSwap::query()->where('shift_id', $swap->shift_id)->whereKeyNot($swap->id)->where('status', 'pending')->update(['status' => 'rejected']);
                }
            }

            $swap->update([
                'status' => $data['decision'] === 'approve' ? 'approved' : 'rejected',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);
        });

        $swap->requester->notify(new HrNotification("Shift request {$swap->status}", "Your request ({$swap->typeLabel()}) for {$swap->shift->starts_at->format('D, M j')} was {$swap->status}.", route('schedule.index', ['week' => $swap->shift->starts_at->toDateString()]), 'swap'));

        if ($swap->status === 'approved' && $swap->type === 'swap' && $swap->targetUser) {
            $swap->targetUser->notify(new HrNotification('You picked up a shift', "You now work {$swap->shift->starts_at->format('D, M j g:i A')}.", route('schedule.index', ['week' => $swap->shift->starts_at->toDateString()]), 'calendar'));
        }

        return back()->with('success', "Shift request {$swap->status}.");
    }
}
