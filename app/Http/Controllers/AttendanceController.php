<?php

namespace App\Http\Controllers;

use App\Models\AttendanceDay;
use App\Models\Setting;
use App\Models\TimeCorrection;
use App\Models\UnscheduledShift;
use App\Notifications\HrNotification;
use App\Services\AttendanceService;
use App\Services\UnscheduledShiftService;
use App\Support\DateInput;
use App\Support\Duration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function __construct(private AttendanceService $attendance, private UnscheduledShiftService $unscheduled) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $month = DateInput::month($request->input('month'));

        $days = AttendanceDay::query()
            ->with('breaks')
            ->where('user_id', $user->id)
            ->betweenDates('work_date', $month->startOfMonth(), $month->endOfMonth())
            ->orderByDesc('work_date')
            ->get();

        $allowance = Setting::breakAllowanceSeconds();
        $clock = $this->attendance->clock($user);

        return view('attendance.index', [
            'today' => $clock['day']?->load('breaks'),
            'clock' => $clock,
            'clockShifts' => $this->unscheduled->onClock($user),
            'unscheduledShifts' => UnscheduledShift::query()->where('user_id', $user->id)->betweenDates('started_at', $month->startOfMonth(), $month->endOfMonth())->latest('started_at')->get(),
            'days' => $days,
            'month' => $month,
            'summary' => [
                'present' => $days->whereNotNull('clock_in_at')->count(),
                'late' => $days->where('is_late', true)->count(),
                'worked' => $days->sum('worked_seconds'),
                'overruns' => $days->filter(fn (AttendanceDay $day) => $day->break_seconds > $allowance)->count(),
            ],
            'corrections' => TimeCorrection::query()->where('user_id', $user->id)->latest()->limit(5)->get(),
            'allowance' => $allowance,
        ]);
    }

    public function clockIn(Request $request): RedirectResponse
    {
        $data = $request->validate(['work_mode' => ['nullable', 'in:office,remote,field']]);
        $day = $this->attendance->clockIn($request->user(), $request->ip(), $data['work_mode'] ?? 'office');

        $message = $day->is_late
            ? "Clocked in at {$day->clock_in_at->format('g:i A')}, {$day->lateLabel()}."
            : "Clocked in at {$day->clock_in_at->format('g:i A')}. Have a great day!";

        return back()->with('success', $message);
    }

    public function startBreak(Request $request): RedirectResponse
    {
        $this->attendance->startBreak($request->user());

        return back()->with('success', 'Break started. Enjoy it!');
    }

    public function endBreak(Request $request): RedirectResponse
    {
        $this->attendance->endBreak($request->user());

        return back()->with('success', 'Welcome back. Break ended.');
    }

    public function clockOut(Request $request): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $day = $this->attendance->clockOut($request->user(), $data['note'] ?? null);

        return redirect()->route('daily-reports.index')
            ->with('success', sprintf('Clocked out. You worked %s today. Please submit your daily report.', Duration::hm($day->worked_seconds)));
    }

    public function requestCorrection(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'work_date' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.today()->subDays(AttendanceDay::EDITABLE_DAYS - 1)->toDateString()],
            'requested_clock_in' => ['nullable', 'date_format:H:i', 'required_without:requested_clock_out'],
            'requested_clock_out' => ['nullable', 'date_format:H:i', 'after:requested_clock_in'],
            'requested_break_minutes' => ['nullable', 'integer', 'min:0', 'max:600'],
            'reason' => ['required', 'string', 'max:1000'],
        ], ['work_date.after_or_equal' => 'Only the last '.AttendanceDay::EDITABLE_DAYS.' days can be corrected.']);

        $day = AttendanceDay::query()->where('user_id', $user->id)->whereDate('work_date', $data['work_date'])->first();

        TimeCorrection::query()->create([...$data, 'user_id' => $user->id, 'attendance_day_id' => $day?->id]);

        $user->approvers()->each(fn ($approver) => $approver->notify(new HrNotification(
            'Timecard correction requested',
            "{$user->name} asked to correct {$data['work_date']}.",
            route('approvals.index'),
            'clock',
        )));

        return back()->with('success', 'Correction request sent to your manager.');
    }
}
