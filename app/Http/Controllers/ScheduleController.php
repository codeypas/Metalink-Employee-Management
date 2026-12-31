<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\AttendanceDay;
use App\Models\Availability;
use App\Models\Department;
use App\Models\LeaveRequest;
use App\Models\Shift;
use App\Models\ShiftSwap;
use App\Models\User;
use App\Notifications\HrNotification;
use App\Support\DateInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ScheduleController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $weekStart = DateInput::date($request->input('week'), CarbonImmutable::today())->startOfWeek(CarbonImmutable::MONDAY);
        $weekEnd = $weekStart->endOfWeek(CarbonImmutable::SUNDAY);
        $departmentId = $user->isAdmin() ? $request->integer('department') ?: null : $user->department_id;

        $people = User::query()
            ->active()
            ->when($departmentId, fn ($query) => $query->where('department_id', $departmentId))
            ->when(! $user->isAdmin() && ! $departmentId, fn ($query) => $query->whereKey($user->id))
            ->orderBy('name')
            ->get(['id', 'name', 'job_title', 'avatar_path', 'hourly_rate', 'department_id', 'role']);

        $canEdit = $user->canManageShifts();

        $shifts = Shift::query()
            ->with('user:id,name,hourly_rate')
            ->whereBetween('starts_at', [$weekStart, $weekEnd])
            ->where(fn ($query) => $query->whereIn('user_id', $people->pluck('id'))
                ->orWhere(fn ($open) => $open->whereNull('user_id')->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))))
            ->when(! $canEdit, fn ($query) => $query->where('is_published', true))
            ->orderBy('starts_at')
            ->get();

        $leave = LeaveRequest::query()
            ->whereIn('user_id', $people->pluck('id'))
            ->where('status', 'approved')
            ->overlapping($weekStart->toDateString(), $weekEnd->toDateString())
            ->get(['user_id', 'start_date', 'end_date']);

        $days = collect(range(0, 6))->map(fn (int $offset) => $weekStart->addDays($offset));

        // Actual clock times: your own, and those of the people you manage.
        $visibleIds = $people->filter(fn (User $person) => $user->is($person) || $user->canManage($person))->pluck('id');
        $actuals = AttendanceDay::query()
            ->with('activeBreak')
            ->whereIn('user_id', $visibleIds)
            ->whereBetween('work_date', [$weekStart->toDateString(), $weekEnd->toDateString().' 23:59:59'])
            ->get();
        $onShiftNow = $user->isManager()
            ? AttendanceDay::query()
                ->with('activeBreak', 'user:id,name,job_title,avatar_path')
                ->whereIn('user_id', $visibleIds->reject(fn (int $id) => $id === $user->id))
                ->whereNotNull('clock_in_at')
                ->whereNull('clock_out_at')
                ->whereDate('work_date', '>=', today()->subDays(AttendanceDay::EDITABLE_DAYS - 1))
                ->orderBy('clock_in_at')
                ->get()
            : collect();

        return view('schedule.index', [
            'weekStart' => $weekStart,
            'days' => $days,
            'people' => $canEdit ? $people : $people->filter(fn (User $person) => $user->is($person) || $shifts->contains('user_id', $person->id))->values(),
            'schedulable' => $canEdit ? $people->filter(fn (User $person) => $user->is($person) || $user->canManage($person))->pluck('id') : collect(),
            'hoursByPerson' => $shifts->whereNotNull('user_id')->groupBy('user_id')->map(fn ($personShifts) => round($personShifts->sum(fn (Shift $shift) => $shift->paidHours()), 1)),
            'grid' => $shifts->whereNotNull('user_id')->groupBy(fn (Shift $shift) => $shift->user_id.'|'.$shift->starts_at->toDateString()),
            'openShifts' => $shifts->whereNull('user_id')->groupBy(fn (Shift $shift) => $shift->starts_at->toDateString()),
            'leave' => $leave,
            'actuals' => $actuals->keyBy(fn (AttendanceDay $day) => $day->user_id.'|'.$day->work_date->toDateString()),
            'onShiftNow' => $onShiftNow,
            'canEdit' => $canEdit,
            'weekLocked' => Shift::isPastDay($weekEnd),
            'firstOpenDay' => max($weekStart, CarbonImmutable::today())->toDateString(),
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'departmentId' => $departmentId,
            'totals' => [
                'hours' => round($shifts->sum(fn (Shift $shift) => $shift->paidHours()), 1),
                'cost' => round($shifts->sum(fn (Shift $shift) => $shift->cost()), 2),
                'drafts' => $shifts->where('is_published', false)->reject(fn (Shift $shift) => $shift->isLocked())->count(),
                'open' => $shifts->whereNull('user_id')->count(),
            ],
            'myRequests' => ShiftSwap::query()->with('shift', 'targetUser:id,name')->where('requester_id', $user->id)->where('type', '!=', 'claim')
                ->where(fn ($query) => $query->where('status', 'pending')->orWhere('updated_at', '>=', now()->subDays(14)))->latest()->limit(5)->get(),
            'colleagues' => User::query()->active()->where('department_id', $user->department_id)->whereKeyNot($user->id)->orderBy('name')->pluck('name', 'id'),
            'availability' => Availability::query()->whereIn('user_id', $people->pluck('id'))->get()->groupBy('user_id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $this->guardOverlap($data);

        $publish = $request->boolean('publish');
        $shift = Shift::query()->create([...$data, 'created_by' => $request->user()->id, 'is_published' => $publish]);
        ActivityLog::record('shift.created', $shift);

        if ($publish) {
            $this->notifyAssignee($shift, 'New shift', 'You have a new shift on');

            return back()->with('success', $shift->user ? "Shift published. {$shift->user->name} can see it now and has been notified." : 'Open shift published. Your team can claim it now.');
        }

        return back()->with('success', 'Shift saved as a draft. Staff cannot see it until you publish.');
    }

    public function update(Request $request, Shift $shift): RedirectResponse
    {
        $this->guardShift($request->user(), $shift);
        $this->guardNotLocked($shift);
        $data = $this->validated($request);
        $this->guardOverlap($data, $shift->id);

        $wasPublished = $shift->is_published;
        $shift->update([...$data, 'is_published' => $wasPublished || $request->boolean('publish')]);

        if ($shift->is_published) {
            $wasPublished
                ? $this->notifyAssignee($shift, 'Shift updated', 'Your shift changed on')
                : $this->notifyAssignee($shift, 'New shift', 'You have a new shift on');
        }

        return back()->with('success', $shift->is_published ? 'Shift saved and visible to staff.' : 'Draft saved. Staff cannot see it until you publish.');
    }

    private function notifyAssignee(Shift $shift, string $title, string $prefix): void
    {
        $shift->user?->notify(new HrNotification(
            $title,
            "{$prefix} {$shift->starts_at->format('D, M j')}, {$shift->starts_at->format('g:i A')}–{$shift->ends_at->format('g:i A')}.",
            route('schedule.index', ['week' => $shift->starts_at->toDateString()]),
            'calendar',
        ));
    }

    public function destroy(Request $request, Shift $shift): RedirectResponse
    {
        $this->guardShift($request->user(), $shift);
        $this->guardNotLocked($shift);
        $shift->delete();

        return back()->with('success', 'Shift removed.');
    }

    public function publish(Request $request): RedirectResponse
    {
        $user = $request->user();
        $weekStart = DateInput::date($request->input('week'), CarbonImmutable::today())->startOfWeek(CarbonImmutable::MONDAY);

        $drafts = Shift::query()
            ->with('user')
            ->where('is_published', false)
            ->whereBetween('starts_at', [max($weekStart, CarbonImmutable::today()), $weekStart->endOfWeek(CarbonImmutable::SUNDAY)])
            ->when(! $user->isAdmin(), fn ($query) => $query->where('department_id', $user->department_id))
            ->get();

        Shift::query()->whereKey($drafts->pluck('id'))->update(['is_published' => true]);

        $drafts->pluck('user')->filter()->unique('id')->each(fn (User $member) => $member->notify(new HrNotification(
            'New schedule published',
            "Your shifts for the week of {$weekStart->format('M j')} are ready.",
            route('schedule.index', ['week' => $weekStart->toDateString()]),
            'calendar',
        )));

        return back()->with('success', "Published {$drafts->count()} shift(s). The team has been notified.");
    }

    public function copyWeek(Request $request): RedirectResponse
    {
        $user = $request->user();
        $weekStart = DateInput::date($request->input('week'), CarbonImmutable::today())->startOfWeek(CarbonImmutable::MONDAY);
        $previous = $weekStart->subWeek();

        if (Shift::isPastDay($weekStart->endOfWeek(CarbonImmutable::SUNDAY))) {
            throw ValidationException::withMessages(['shift' => 'This week has already passed, so it can no longer be scheduled.']);
        }

        $source = Shift::query()
            ->whereBetween('starts_at', [$previous, $previous->endOfWeek(CarbonImmutable::SUNDAY)])
            ->when(! $user->isAdmin(), fn ($query) => $query->where('department_id', $user->department_id))
            ->get()
            ->reject(fn (Shift $shift) => Shift::isPastDay($shift->starts_at->addWeek()));

        $copied = DB::transaction(function () use ($source, $user) {
            $copied = 0;

            foreach ($source as $shift) {
                $data = [
                    ...$shift->only(['user_id', 'department_id', 'break_minutes', 'position', 'location', 'notes']),
                    'starts_at' => $shift->starts_at->addWeek(),
                    'ends_at' => $shift->ends_at->addWeek(),
                ];

                if ($data['user_id'] && $this->hasClash($data)) {
                    continue;
                }

                Shift::query()->create([...$data, 'created_by' => $user->id, 'is_published' => false]);
                $copied++;
            }

            return $copied;
        });

        return back()->with('success', "Copied {$copied} shift(s) from last week as drafts. Past days and clashing shifts were skipped.");
    }

    public function claim(Request $request, Shift $shift): RedirectResponse
    {
        $user = $request->user();

        if (! $shift->isOpen() || ! $shift->is_published || $shift->starts_at->isPast() || ($shift->department_id && $shift->department_id !== $user->department_id)) {
            throw ValidationException::withMessages(['shift' => 'This shift is not open for you to claim.']);
        }

        ShiftSwap::query()->firstOrCreate(
            ['shift_id' => $shift->id, 'requester_id' => $user->id, 'status' => 'pending'],
            ['type' => 'claim'],
        );

        $user->approvers()->each(fn (User $approver) => $approver->notify(new HrNotification('Open shift claimed', "{$user->name} wants the open shift on {$shift->starts_at->format('D, M j')}.", route('approvals.index'), 'calendar')));

        return back()->with('success', 'Request sent. Your manager will confirm the shift.');
    }

    /**
     * An employee asks to change their own shift: new times, swap with a colleague, or give it away.
     */
    public function requestSwap(Request $request, Shift $shift): RedirectResponse
    {
        $user = $request->user();
        abort_unless($shift->user_id === $user->id, 403);

        if ($shift->starts_at->isPast()) {
            throw ValidationException::withMessages(['shift' => 'This shift has already started, so it can no longer be changed.']);
        }

        if (ShiftSwap::query()->where('shift_id', $shift->id)->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['shift' => 'You already have a request waiting for this shift.']);
        }

        $data = $request->validate([
            'type' => ['required', Rule::in(['change', 'swap', 'drop'])],
            'date' => ['required_if:type,change', 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time' => ['required_if:type,change', 'nullable', 'date_format:H:i'],
            'end_time' => ['required_if:type,change', 'nullable', 'date_format:H:i'],
            'target_user_id' => ['required_if:type,swap', 'nullable', Rule::exists('users', 'id')->where('department_id', $user->department_id)->where('status', 'active'), Rule::notIn([$user->id])],
            'reason' => ['required', 'string', 'max:500'],
        ], ['target_user_id.required_if' => 'Choose who you want to swap with.']);

        [$startsAt, $endsAt] = $data['type'] === 'change' ? $this->requestedTimes($data) : [null, null];

        ShiftSwap::query()->create([
            'shift_id' => $shift->id,
            'requester_id' => $user->id,
            'target_user_id' => $data['type'] === 'swap' ? $data['target_user_id'] : null,
            'type' => $data['type'],
            'requested_starts_at' => $startsAt,
            'requested_ends_at' => $endsAt,
            'reason' => $data['reason'],
        ]);

        $user->approvers()->each(fn (User $approver) => $approver->notify(new HrNotification('Shift change requested', "{$user->name} asked to change their shift on {$shift->starts_at->format('D, M j')}.", route('approvals.index'), 'swap')));

        return back()->with('success', 'Request sent. Your manager has been notified and you will hear back here.');
    }

    /**
     * The requester withdraws a request that hasn't been decided yet.
     */
    public function cancelSwap(Request $request, ShiftSwap $swap): RedirectResponse
    {
        abort_unless($swap->requester_id === $request->user()->id, 403);

        if ($swap->status !== 'pending') {
            throw ValidationException::withMessages(['swap' => 'This request has already been decided.']);
        }

        $swap->update(['status' => 'cancelled']);

        return back()->with('success', 'Request withdrawn.');
    }

    /**
     * @param  array{date: string, start_time: string, end_time: string}  $data
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function requestedTimes(array $data): array
    {
        $startsAt = CarbonImmutable::parse("{$data['date']} {$data['start_time']}");
        $endsAt = CarbonImmutable::parse("{$data['date']} {$data['end_time']}");
        $endsAt = $endsAt->lessThanOrEqualTo($startsAt) ? $endsAt->addDay() : $endsAt;

        if ($startsAt->isPast()) {
            throw ValidationException::withMessages(['start_time' => 'The new start time has already passed.']);
        }

        if ($startsAt->diffInHours($endsAt) > 16) {
            throw ValidationException::withMessages(['end_time' => 'A shift cannot be longer than 16 hours.']);
        }

        return [$startsAt, $endsAt];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'user_id' => ['nullable', 'exists:users,id'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'break_minutes' => ['required', 'integer', 'min:0', 'max:240'],
            'position' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], ['date.after_or_equal' => 'Past days are locked. Shifts can only be added for today or later.']);

        $manager = $request->user();

        if (! empty($data['user_id'])) {
            $employee = User::query()->findOrFail($data['user_id']);
            abort_unless($manager->canManage($employee) || $manager->is($employee), 403, 'You cannot schedule this employee.');
            $data['department_id'] = $employee->department_id;
        } elseif (! $manager->isAdmin()) {
            $data['department_id'] = $manager->department_id;
        }

        $startsAt = CarbonImmutable::parse("{$data['date']} {$data['start_time']}");
        $endsAt = CarbonImmutable::parse("{$data['date']} {$data['end_time']}");

        if ($endsAt->lessThanOrEqualTo($startsAt)) {
            $endsAt = $endsAt->addDay();
        }

        unset($data['date'], $data['start_time'], $data['end_time']);

        return [...$data, 'starts_at' => $startsAt, 'ends_at' => $endsAt];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function guardOverlap(array $data, ?int $ignoreId = null): void
    {
        if (empty($data['user_id'])) {
            return;
        }

        if ($this->hasClash($data, $ignoreId)) {
            throw ValidationException::withMessages(['start_time' => 'This employee already has a shift at that time.']);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function hasClash(array $data, ?int $ignoreId = null): bool
    {
        return Shift::query()
            ->where('user_id', $data['user_id'])
            ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
            ->where('starts_at', '<', $data['ends_at'])
            ->where('ends_at', '>', $data['starts_at'])
            ->exists();
    }

    private function guardNotLocked(Shift $shift): void
    {
        if ($shift->isLocked()) {
            throw ValidationException::withMessages(['shift' => 'This shift is in the past and can no longer be changed.']);
        }
    }

    private function guardShift(User $manager, Shift $shift): void
    {
        $allowed = $manager->isAdmin()
            || ($shift->user && $manager->canManage($shift->user))
            || ($shift->user_id === null && $shift->department_id === $manager->department_id);

        abort_unless($allowed, 403);
    }
}
