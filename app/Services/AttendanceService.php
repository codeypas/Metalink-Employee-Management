<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\AttendanceDay;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Clock in, breaks and clock out. Server time is the only source of truth.
 */
class AttendanceService
{
    public function today(User $user): ?AttendanceDay
    {
        return AttendanceDay::query()
            ->with('activeBreak')
            ->where('user_id', $user->id)
            ->whereDate('work_date', today())
            ->first();
    }

    /**
     * An open day from a previous date that was never clocked out.
     */
    public function openDay(User $user): ?AttendanceDay
    {
        return AttendanceDay::query()
            ->with('activeBreak')
            ->where('user_id', $user->id)
            ->whereNotNull('clock_in_at')
            ->whereNull('clock_out_at')
            ->latest('work_date')
            ->first();
    }

    public function clockIn(User $user, ?string $ipAddress = null, string $workMode = 'office'): AttendanceDay
    {
        $this->guardIpAddress($ipAddress, $workMode);

        return DB::transaction(function () use ($user, $ipAddress, $workMode) {
            $existing = AttendanceDay::query()
                ->where('user_id', $user->id)
                ->whereDate('work_date', today())
                ->lockForUpdate()
                ->first();

            if ($existing?->clock_in_at) {
                throw ValidationException::withMessages(['attendance' => 'You have already clocked in today.']);
            }

            $now = now();
            $lateMinutes = $this->lateMinutes($now);

            $day = $existing ?? new AttendanceDay(['user_id' => $user->id, 'work_date' => today()]);
            $day->fill([
                'clock_in_at' => $now,
                'is_late' => $lateMinutes > 0,
                'late_minutes' => $lateMinutes,
                'work_mode' => $workMode,
                'clock_in_ip' => $ipAddress,
            ])->save();

            ActivityLog::record('attendance.clock_in', $day);

            return $day->load('activeBreak');
        });
    }

    public function startBreak(User $user): AttendanceDay
    {
        return DB::transaction(function () use ($user) {
            $day = $this->lockedOpenDay($user);

            if ($day->activeBreak) {
                throw ValidationException::withMessages(['attendance' => 'You are already on a break.']);
            }

            $day->breaks()->create(['started_at' => now()]);

            return $day->refresh()->load('activeBreak');
        });
    }

    public function endBreak(User $user): AttendanceDay
    {
        return DB::transaction(function () use ($user) {
            $day = $this->lockedOpenDay($user);

            if (! $day->activeBreak) {
                throw ValidationException::withMessages(['attendance' => 'You are not on a break.']);
            }

            $this->closeBreak($day, now());

            return $day->refresh()->load('activeBreak');
        });
    }

    public function clockOut(User $user, ?string $note = null): AttendanceDay
    {
        return DB::transaction(function () use ($user, $note) {
            $day = $this->lockedOpenDay($user);
            $this->closeDay($day, now(), false, $note);

            ActivityLog::record('attendance.clock_out', $day);

            return $day->refresh();
        });
    }

    /**
     * Close every day still open from before today, at the configured cut-off time.
     */
    public function autoCloseForgottenDays(): int
    {
        [$hour, $minute] = array_map('intval', explode(':', (string) Setting::get('auto_clock_out')));
        $closed = 0;

        AttendanceDay::query()
            ->with('activeBreak')
            ->whereNotNull('clock_in_at')
            ->whereNull('clock_out_at')
            ->whereDate('work_date', '<', today())
            ->each(function (AttendanceDay $day) use ($hour, $minute, &$closed) {
                $cutOff = $day->work_date->copy()->setTime($hour, $minute);
                $this->closeDay($day, $cutOff->lessThan($day->clock_in_at) ? $day->clock_in_at : $cutOff, true);
                $closed++;
            });

        return $closed;
    }

    /**
     * Recalculate a day after an approved correction.
     */
    public function recalculate(AttendanceDay $day): void
    {
        if ($day->clock_in_at && $day->clock_out_at) {
            $elapsed = (int) $day->clock_in_at->diffInSeconds($day->clock_out_at);
            $day->worked_seconds = max(0, $elapsed - $day->break_seconds);
            $lateMinutes = $this->lateMinutes($day->clock_in_at);
            $day->is_late = $lateMinutes > 0;
            $day->late_minutes = $lateMinutes;
            $day->save();
        }
    }

    public function lateMinutes(CarbonInterface $clockIn): int
    {
        [$hour, $minute] = array_map('intval', explode(':', (string) Setting::get('work_start')));
        $start = $clockIn->copy()->setTime($hour, $minute);
        $deadline = $start->copy()->addMinutes((int) Setting::get('grace_minutes'));

        return $clockIn->greaterThan($deadline) ? (int) $start->diffInMinutes($clockIn) : 0;
    }

    private function closeDay(AttendanceDay $day, CarbonInterface $at, bool $automatic, ?string $note = null): void
    {
        if ($day->activeBreak) {
            $this->closeBreak($day, $at);
            $day->refresh();
        }

        $elapsed = (int) $day->clock_in_at->diffInSeconds($at);

        $day->fill([
            'clock_out_at' => $at,
            'worked_seconds' => max(0, $elapsed - $day->break_seconds),
            'auto_closed' => $automatic,
            'note' => $note ?? $day->note,
        ])->save();
    }

    private function closeBreak(AttendanceDay $day, CarbonInterface $at): void
    {
        $break = $day->activeBreak;
        $break->update(['ended_at' => $at]);
        $day->increment('break_seconds', (int) $break->started_at->diffInSeconds($at));
    }

    private function lockedOpenDay(User $user): AttendanceDay
    {
        $day = AttendanceDay::query()
            ->with('activeBreak')
            ->where('user_id', $user->id)
            ->whereNotNull('clock_in_at')
            ->whereNull('clock_out_at')
            ->latest('work_date')
            ->lockForUpdate()
            ->first();

        if (! $day) {
            throw ValidationException::withMessages(['attendance' => 'You are not clocked in.']);
        }

        return $day;
    }

    private function guardIpAddress(?string $ipAddress, string $workMode): void
    {
        $allowed = array_filter(array_map('trim', explode(',', (string) Setting::get('restrict_clock_in_ips'))));

        if ($workMode === 'office' && $allowed !== [] && ! in_array($ipAddress, $allowed, true)) {
            throw ValidationException::withMessages(['attendance' => 'Office clock-in is only allowed from the office network. Choose "Remote" if you are working from elsewhere.']);
        }
    }
}
