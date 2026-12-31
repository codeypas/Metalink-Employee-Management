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
 * Managers fix today's attendance for their team: start or end a missed shift, breaks, and statuses.
 * Only today can be changed; earlier days are locked.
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
        $at = $this->timeToday($request);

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
