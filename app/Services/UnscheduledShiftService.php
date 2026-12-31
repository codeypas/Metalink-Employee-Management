<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\AttendanceDay;
use App\Models\UnscheduledShift;
use App\Models\User;
use App\Notifications\HrNotification;
use App\Support\Duration;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Unscheduled shifts: the employee starts and ends one, then a manager approves or rejects it.
 */
class UnscheduledShiftService
{
    public function __construct(private AttendanceService $attendance) {}

    /**
     * The shifts to show on someone's time clock: today's, and one that is still running from earlier.
     *
     * @return Collection<int, UnscheduledShift>
     */
    public function onClock(User $user): Collection
    {
        return UnscheduledShift::query()
            ->where('user_id', $user->id)
            ->where(fn ($query) => $query->running()->orWhere('started_at', '>=', today()))
            ->orderBy('started_at')
            ->get();
    }

    public function start(User $user, string $reason, string $workMode, ?string $ipAddress): UnscheduledShift
    {
        $this->attendance->guardIpAddress($ipAddress, $workMode);

        $shift = DB::transaction(function () use ($user, $reason, $workMode) {
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            if ($this->attendance->openDay($user)) {
                $this->fail('You are already clocked in. Clock out before you start an unscheduled shift.');
            }

            if (UnscheduledShift::query()->where('user_id', $user->id)->running()->exists()) {
                $this->fail('You already have an unscheduled shift running.');
            }

            return UnscheduledShift::query()->create([
                'user_id' => $user->id, 'started_at' => now(), 'reason' => $reason, 'work_mode' => $workMode, 'status' => 'pending',
            ]);
        });

        ActivityLog::record('unscheduled_shift.started', $shift);
        $this->tellManagers($user, 'Unscheduled shift started', "{$user->name} started at {$shift->started_at->format('g:i A')}: {$reason}");

        return $shift;
    }

    public function finish(User $user, int $breakMinutes): UnscheduledShift
    {
        $shift = DB::transaction(function () use ($user, $breakMinutes) {
            $shift = UnscheduledShift::query()->where('user_id', $user->id)->running()->lockForUpdate()->first()
                ?? $this->fail('You have no unscheduled shift running.');

            $this->guardTimes($shift->started_at, now(), $breakMinutes);
            $shift->finishAt(now(), $breakMinutes)->save();

            return $shift;
        });

        ActivityLog::record('unscheduled_shift.finished', $shift);
        $this->tellManagers($user, 'Unscheduled shift to approve', "{$user->name} worked {$shift->started_at->format('D, M j, g:i A')} to {$shift->ended_at->format('g:i A')} (".Duration::hm($shift->worked_seconds).').');

        return $shift;
    }

    /**
     * Approve a shift, optionally with corrected times (for example when the employee forgot to end it).
     *
     * @param  array{started_at: CarbonInterface, ended_at: CarbonInterface, break_minutes: int}|null  $corrected
     */
    public function approve(UnscheduledShift $shift, User $manager, ?array $corrected = null): UnscheduledShift
    {
        return $this->decide($shift, $manager, 'approved', function (UnscheduledShift $shift) use ($corrected) {
            if ($corrected) {
                $this->guardTimes($corrected['started_at'], $corrected['ended_at'], $corrected['break_minutes']);
                $shift->fill(['started_at' => $corrected['started_at']])->finishAt($corrected['ended_at'], $corrected['break_minutes']);
            }

            if (! $shift->ended_at) {
                $this->fail('This shift is still running. Use "Adjust times" to set when it ended, then approve it.');
            }

            $this->guardDoublePay($shift);
        });
    }

    public function reject(UnscheduledShift $shift, User $manager): UnscheduledShift
    {
        return $this->decide($shift, $manager, 'rejected', fn (UnscheduledShift $shift) => $shift->ended_at ??= now());
    }

    /**
     * @param  callable(UnscheduledShift): mixed  $prepare
     */
    private function decide(UnscheduledShift $shift, User $manager, string $status, callable $prepare): UnscheduledShift
    {
        $shift = DB::transaction(function () use ($shift, $manager, $status, $prepare) {
            $shift = UnscheduledShift::query()->with('user')->lockForUpdate()->findOrFail($shift->id);

            if ($shift->status !== 'pending') {
                $this->fail('This shift was already decided.');
            }

            $prepare($shift);
            $shift->fill(['status' => $status, 'reviewed_by' => $manager->id, 'reviewed_at' => now()])->save();

            return $shift;
        });

        ActivityLog::record("unscheduled_shift.{$status}", $shift);
        $shift->user->notify(new HrNotification(
            "Unscheduled shift {$status}",
            "{$manager->name} {$status} your shift on {$shift->started_at->format('D, M j')}, {$shift->started_at->format('g:i A')} to {$shift->ended_at->format('g:i A')}.",
            route('attendance.index'),
            'clock',
        ));

        return $shift;
    }

    private function guardTimes(CarbonInterface $start, CarbonInterface $end, int $breakMinutes): void
    {
        if ($end->isFuture() || $start->isFuture()) {
            $this->fail('Times cannot be later than now.');
        }

        if ($breakMinutes > 0 && $breakMinutes * 60 >= $start->diffInSeconds($end)) {
            $this->fail('The break is longer than the shift.');
        }
    }

    /**
     * The same time must never be paid twice: once on the timecard and once here.
     */
    private function guardDoublePay(UnscheduledShift $shift): void
    {
        $onTimecard = AttendanceDay::query()
            ->where('user_id', $shift->user_id)
            ->where('clock_in_at', '<', $shift->ended_at)
            ->where(fn ($query) => $query->whereNull('clock_out_at')->orWhere('clock_out_at', '>', $shift->started_at))
            ->exists();
        $onOtherShift = UnscheduledShift::query()
            ->where('user_id', $shift->user_id)
            ->whereKeyNot($shift->id)
            ->overlapping($shift->started_at, $shift->ended_at)
            ->exists();

        if ($onTimecard || $onOtherShift) {
            $this->fail('These times overlap with other hours already recorded for this person. Adjust the times first.');
        }
    }

    private function tellManagers(User $user, string $title, string $body): void
    {
        $user->approvers()->each(fn (User $manager) => $manager->notify(new HrNotification($title, $body, route('approvals.index'), 'clock')));
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['unscheduled_shift' => $message]);
    }
}
