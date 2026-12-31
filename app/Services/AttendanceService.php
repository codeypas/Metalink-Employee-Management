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

    /**
     * Start the day. A manager may do it for someone who forgot ($by), at an earlier time today ($at).
     */
    public function clockIn(User $user, ?string $ipAddress = null, string $workMode = 'office', ?User $by = null, ?CarbonInterface $at = null): AttendanceDay
    {
        if (! $by) {
            $this->guardIpAddress($ipAddress, $workMode);
        }

        return DB::transaction(function () use ($user, $ipAddress, $workMode, $by, $at) {
            $existing = AttendanceDay::query()
                ->where('user_id', $user->id)
                ->whereDate('work_date', today())
                ->lockForUpdate()
                ->first();

            if ($existing?->clock_in_at) {
                throw ValidationException::withMessages(['attendance' => $by ? "{$user->name} has already clocked in today." : 'You have already clocked in today.']);
            }

            $clockInAt = $at ?? now();
            $lateMinutes = $this->lateMinutes($clockInAt);

            $day = $existing ?? new AttendanceDay(['user_id' => $user->id, 'work_date' => today()]);
            $day->fill([
                'clock_in_at' => $clockInAt,
                'is_late' => $lateMinutes > 0,
                'late_minutes' => $lateMinutes,
                'work_mode' => $workMode,
                'clock_in_ip' => $by ? null : $ipAddress,
                'status' => null,
                'updated_by' => $by?->id,
            ])->save();

            ActivityLog::record('attendance.clock_in', $day, $by ? ['on_behalf_of' => $user->id] : []);

            return $day->load('activeBreak');
        });
    }

    public function startBreak(User $user, ?User $by = null): AttendanceDay
    {
        return DB::transaction(function () use ($user, $by) {
            $day = $this->lockedOpenDay($user, $by);

            if ($day->activeBreak) {
                throw ValidationException::withMessages(['attendance' => $by ? "{$user->name} is already on a break." : 'You are already on a break.']);
            }

            $day->breaks()->create(['started_at' => now()]);

            return $day->refresh()->load('activeBreak');
        });
    }

    public function endBreak(User $user, ?User $by = null): AttendanceDay
    {
        return DB::transaction(function () use ($user, $by) {
            $day = $this->lockedOpenDay($user, $by);

            if (! $day->activeBreak) {
                throw ValidationException::withMessages(['attendance' => $by ? "{$user->name} is not on a break." : 'You are not on a break.']);
            }

            $this->closeBreak($day, now());

            return $day->refresh()->load('activeBreak');
        });
    }

    /**
     * End the day. A manager may do it for someone who forgot ($by), at an earlier time today ($at).
     */
    public function clockOut(User $user, ?string $note = null, ?User $by = null, ?CarbonInterface $at = null): AttendanceDay
    {
        return DB::transaction(function () use ($user, $note, $by, $at) {
            $day = $this->lockedOpenDay($user, $by);
            $clockOutAt = $at ?? now();

            if ($clockOutAt->lessThan($day->activeBreak?->started_at ?? $day->clock_in_at)) {
                throw ValidationException::withMessages(['time' => 'The end time must be after the shift (and any running break) started.']);
            }

            $this->closeDay($day, $clockOutAt, false, $note);

            if ($by) {
                $day->update(['updated_by' => $by->id]);
            }

            ActivityLog::record('attendance.clock_out', $day, $by ? ['on_behalf_of' => $user->id] : []);

            return $day->refresh();
        });
    }

    /**
     * A manager marks today's attendance by hand (no-show, sick, excused), or clears it with null.
     */
    public function setStatus(User $user, ?string $status, User $by): AttendanceDay
    {
        return DB::transaction(function () use ($user, $status, $by) {
            $day = AttendanceDay::query()
                ->where('user_id', $user->id)
                ->whereDate('work_date', today())
                ->lockForUpdate()
                ->first() ?? new AttendanceDay(['user_id' => $user->id, 'work_date' => today()]);

            if ($status === 'no_show' && $day->clock_in_at) {
                throw ValidationException::withMessages(['status' => "{$user->name} has clocked in today, so they cannot be marked as a no-show."]);
            }

            $day->fill(['status' => $status, 'updated_by' => $by->id])->save();
            ActivityLog::record('attendance.status', $day, ['status' => $status, 'on_behalf_of' => $user->id]);

            return $day;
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

    /**
     * The open day to act on. Managers can only act on today: past days are locked.
     */
    private function lockedOpenDay(User $user, ?User $by = null): AttendanceDay
    {
        $day = AttendanceDay::query()
            ->with('activeBreak')
            ->where('user_id', $user->id)
            ->whereNotNull('clock_in_at')
            ->whereNull('clock_out_at')
            ->when($by, fn ($query) => $query->whereDate('work_date', today()))
            ->latest('work_date')
            ->lockForUpdate()
            ->first();

        if (! $day) {
            throw ValidationException::withMessages(['attendance' => $by ? "{$user->name} is not clocked in today." : 'You are not clocked in.']);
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
