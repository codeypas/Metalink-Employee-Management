<?php

namespace App\Http\Controllers;

use App\Models\AttendanceDay;
use App\Models\User;
use App\Notifications\HrNotification;
use App\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Managers fix their team's attendance: start or end a missed shift, breaks, statuses and times.
 * Starting a shift and statuses are for today; ending a shift and editing times work for the last 7 days.
 */
class TeamAttendanceController extends Controller
{
    public function __construct(private AttendanceService $attendance) {}

    public function clockIn(Request $request, User $person): RedirectResponse
    {
        $manager = $this->authorizeFor($request, $person);
        $at = $this->timeToday($request);

        $day = $this->attendance->clockIn($person, null, $request->input('work_mode') === 'remote' ? 'remote' : 'office', $manager, $at);
        $this->tell($person, 'Shift started for you', "{$manager->name} started your shift at {$day->clock_in_at->format('g:i A')}.");

        return back()->with('success', "Started {$person->name}'s shift at {$day->clock_in_at->format('g:i A')}.");
    }

    public function startBreak(Request $request, User $person): RedirectResponse
    {
        $manager = $this->authorizeFor($request, $person);
        $this->attendance->startBreak($person, $manager);

        return back()->with('success', "{$person->name} is now on a break.");
    }

    public function endBreak(Request $request, User $person): RedirectResponse
    {
        $manager = $this->authorizeFor($request, $person);
        $this->attendance->endBreak($person, $manager);

        return back()->with('success', "{$person->name}'s break has ended.");
    }

    public function clockOut(Request $request, User $person): RedirectResponse
    {
        $manager = $this->authorizeFor($request, $person);
        $at = $this->timeOnOpenDay($request, $person);

        $day = $this->attendance->clockOut($person, null, $manager, $at);
        $this->tell($person, 'Shift ended for you', "{$manager->name} ended your shift at {$day->clock_out_at->format('g:i A')}.");

        return back()->with('success', "Ended {$person->name}'s shift at {$day->clock_out_at->format('g:i A')}.");
    }

    public function status(Request $request, User $person): RedirectResponse
    {
        $manager = $this->authorizeFor($request, $person);
        $status = $request->validate(['status' => ['nullable', Rule::in(array_keys(AttendanceDay::STATUSES))]])['status'] ?? null;

        $day = $this->attendance->setStatus($person, $status, $manager);

        if ($status) {
            $this->tell($person, 'Attendance updated', "{$manager->name} marked you as {$day->markedStatusLabel()} today.");
        }

        return back()->with('success', $status ? "{$person->name} marked as {$day->markedStatusLabel()} today." : "Cleared {$person->name}'s status for today.");
    }

    /**
     * Set a day's clock-in, clock-out and break by hand. Allowed for the last 7 days only.
     */
    public function edit(Request $request, User $person): RedirectResponse
    {
        $manager = $this->authorizeFor($request, $person);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'clock_in' => ['required', 'date_format:H:i'],
            'clock_out' => ['nullable', 'date_format:H:i'],
            'break_minutes' => ['required', 'integer', 'min:0', 'max:600'],
        ]);

        $day = $this->attendance->editDay($person, CarbonImmutable::parse($data['date']), $data['clock_in'], $data['clock_out'] ?? null, (int) $data['break_minutes'], $manager);
        $this->tell($person, 'Timecard updated', "{$manager->name} set your times for {$day->work_date->format('D, M j')}: {$day->clock_in_at->format('g:i A')}".($day->clock_out_at ? " to {$day->clock_out_at->format('g:i A')}" : ', still clocked in').'.');

        return back()->with('success', "Saved {$person->name}'s times for {$day->work_date->format('D, M j')}.");
    }

    /**
     * An optional "HH:MM" on the day the open shift started (the next day if it is earlier than the start).
     */
    private function timeOnOpenDay(Request $request, User $person): ?CarbonImmutable
    {
        $time = $request->validate(['time' => ['nullable', 'date_format:H:i']])['time'] ?? null;
        $day = $this->attendance->openDayFor($person);

        if (! $time || ! $day) {
            return null;
        }

        $at = CarbonImmutable::parse($day->clock_in_at->toDateString())->setTimeFromTimeString($time);
        $at = $at->lessThan($day->clock_in_at) ? $at->addDay() : $at;

        if ($at->isFuture()) {
            throw ValidationException::withMessages(['time' => 'The time cannot be later than now.']);
        }

        return $at;
    }

    private function authorizeFor(Request $request, User $person): User
    {
        $manager = $request->user();
        abort_unless($person->status === 'active' && $manager->canManage($person), 403, 'You cannot manage this employee\'s attendance.');

        return $manager;
    }

    /**
     * An optional "HH:MM" time today. It cannot be in the future.
     */
    private function timeToday(Request $request): ?CarbonImmutable
    {
        $time = $request->validate(['time' => ['nullable', 'date_format:H:i']])['time'] ?? null;

        if (! $time) {
            return null;
        }

        $at = CarbonImmutable::today()->setTimeFromTimeString($time);

        if ($at->isFuture()) {
            throw ValidationException::withMessages(['time' => 'The time cannot be later than now.']);
        }

        return $at;
    }

    private function tell(User $person, string $title, string $body): void
    {
        $person->notify(new HrNotification($title, $body, route('attendance.index'), 'clock'));
    }
}
