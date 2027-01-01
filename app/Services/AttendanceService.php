<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\AttendanceDay;
use App\Models\LeaveRequest;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\UnscheduledShift;
use App\Models\User;
use App\Notifications\HrNotification;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Clock in, breaks and clock out. Server time is the only source of truth.
 */
class AttendanceService
{
    /**
     * What someone's time clock shows now: the day on the clock, and the shift they can clock in for.
     * Clock-in opens 59 minutes before a published shift and stays open until it ends. Each date has one timecard.
     * "opens_at" is set when a shift later today cannot be started yet.
     *
     * @return array{day: ?AttendanceDay, shift: ?Shift, can_clock_in: bool, opens_at: ?CarbonInterface}
     */
    public function clock(User $user): array
    {
        $days = AttendanceDay::query()
            ->with('activeBreak')
            ->where('user_id', $user->id)
            ->where(fn ($query) => $query->whereDate('work_date', '>=', today()->subDay())
                ->orWhere(fn ($open) => $open->whereNotNull('clock_in_at')->whereNull('clock_out_at')))
            ->latest('work_date')
            ->get();

        if ($open = $days->first(fn (AttendanceDay $day) => $day->isOpen())) {
            return ['day' => $open, 'shift' => null, 'can_clock_in' => false, 'opens_at' => null];
        }

        $today = $days->first(fn (AttendanceDay $day) => $day->work_date->isToday());
        $usedDates = $days->whereNotNull('clock_in_at')->map(fn (AttendanceDay $day) => $day->work_date->toDateString());
        $earlyMinutes = (int) config('hr.early_clock_in_minutes');
        $latestStart = now()->addMinutes($earlyMinutes);

        $shift = Shift::query()
            ->where('user_id', $user->id)
            ->where('is_published', true)
            ->where('ends_at', '>', now())
            ->where('starts_at', '<=', $latestStart->max(now()->endOfDay()))
            ->orderBy('starts_at')
            ->get()
            ->first(fn (Shift $shift) => ! $usedDates->contains($shift->starts_at->toDateString()));
        $isOpenNow = $shift !== null && $shift->starts_at->lessThanOrEqualTo($latestStart);

        return [
            'day' => $isOpenNow && $today?->clock_in_at ? null : $today,
            'shift' => $shift,
            // The super admin has nobody to approve unscheduled shifts, so they can always clock in.
            'can_clock_in' => $isOpenNow || ($user->role === Role::SuperAdmin && ! $today?->clock_in_at),
            'opens_at' => $shift && ! $isOpenNow ? $shift->starts_at->copy()->subMinutes($earlyMinutes) : null,
        ];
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
     * Start the day. Employees need a shift that is open for clock-in (see clock()).
     * A manager may do it for someone who forgot ($by), at an earlier time today ($at).
     */
    public function clockIn(User $user, ?string $ipAddress = null, string $workMode = 'office', ?User $by = null, ?CarbonInterface $at = null): AttendanceDay
    {
        if (! $by) {
            $this->guardIpAddress($ipAddress, $workMode);
        }

        return DB::transaction(function () use ($user, $ipAddress, $workMode, $by, $at) {
            $this->closeEarlierOpenDays($user);
            $workDate = $by ? today() : $this->clockInDate($user);

            $existing = AttendanceDay::query()
                ->where('user_id', $user->id)
                ->whereDate('work_date', $workDate)
                ->lockForUpdate()
                ->first();

            if ($existing?->clock_in_at) {
                throw ValidationException::withMessages(['attendance' => $by ? "{$user->name} has already clocked in today." : 'You have already clocked in today.']);
            }

            $clockInAt = $at ?? now();
            $this->guardAgainstUnscheduledShift($user->id, $clockInAt, now()->addSecond());
            $lateMinutes = $this->lateMinutes($clockInAt, $user->id, $workDate);

            $day = $existing ?? new AttendanceDay(['user_id' => $user->id, 'work_date' => $workDate]);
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

    /**
     * The date of the shift being started: tomorrow's date for a shift just after midnight.
     */
    private function clockInDate(User $user): CarbonInterface
    {
        $clock = $this->clock($user);

        if ($clock['can_clock_in'] || $clock['day']?->clock_in_at) {
            return $clock['can_clock_in'] && $clock['shift'] && ! $clock['opens_at'] ? $clock['shift']->starts_at->copy()->startOfDay() : today();
        }

        throw ValidationException::withMessages(['attendance' => $clock['opens_at']
            ? "You can clock in from {$clock['opens_at']->format('g:i A')} for your {$clock['shift']->starts_at->format('g:i A')} shift."
            : 'You have no shift to clock in for right now. Start an unscheduled shift instead.']);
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
     * Anyone still clocked in 24 hours after starting is clocked out at their scheduled end time.
     */
    public function autoCloseForgottenDays(): int
    {
        $closed = 0;

        AttendanceDay::query()
            ->with('activeBreak', 'user')
            ->whereNotNull('clock_in_at')
            ->whereNull('clock_out_at')
            ->where('clock_in_at', '<=', now()->subDay())
            ->each(function (AttendanceDay $day) use (&$closed) {
                $closedAt = $this->autoClose($day);
                $day->user?->notify(new HrNotification(
                    'You were clocked out automatically',
                    "You didn't clock out on {$day->work_date->format('D, M j')}, so you were clocked out at {$closedAt->format('g:i A')}, your scheduled end. Ask your manager within 7 days if this is wrong.",
                    route('attendance.index'),
                    'clock',
                ));
                $closed++;
            });

        return $closed;
    }

    /**
     * When the person should have finished: the end of their scheduled shift that day,
     * or the company's normal end of day when they had no shift.
     */
    public function scheduledEnd(AttendanceDay $day): CarbonInterface
    {
        $shift = $this->scheduledShift($day->user_id, $day->clock_in_at ?? $day->work_date, $day->work_date);

        if ($shift) {
            return $shift->ends_at;
        }

        [$hour, $minute] = array_map('intval', explode(':', (string) Setting::get('work_end')));

        return $day->work_date->copy()->setTime($hour, $minute);
    }

    /**
     * The published shift someone was meant to work on a date (the date of $at by default):
     * the one not finished at $at, else the first.
     */
    public function scheduledShift(int $userId, CarbonInterface $at, ?CarbonInterface $date = null): ?Shift
    {
        $shifts = Shift::query()
            ->where('user_id', $userId)
            ->where('is_published', true)
            ->whereDate('starts_at', ($date ?? $at)->toDateString())
            ->orderBy('starts_at')
            ->get();

        return $shifts->first(fn (Shift $shift) => $shift->ends_at->greaterThan($at)) ?? $shifts->first();
    }

    /**
     * Send each "you haven't clocked in" and "you forgot to clock out" reminder once.
     *
     * @return array{clock_in: int, clock_out: int}
     */
    public function sendReminders(): array
    {
        $sent = ['clock_in' => 0, 'clock_out' => 0];

        Shift::query()
            ->with('user')
            ->where('is_published', true)
            ->whereNotNull('user_id')
            ->whereNull('clock_in_reminded_at')
            ->whereBetween('starts_at', [now()->subHours(12), now()->subMinutes(15)])
            ->each(function (Shift $shift) use (&$sent) {
                $user = $shift->user;
                $day = AttendanceDay::query()->where('user_id', $shift->user_id)->whereDate('work_date', $shift->starts_at)->first();
                $onLeave = LeaveRequest::query()->where('user_id', $shift->user_id)->where('status', 'approved')
                    ->overlapping($shift->starts_at->toDateString(), $shift->starts_at->toDateString())->exists();

                $shift->update(['clock_in_reminded_at' => now()]);

                if (! $user || $user->status !== 'active' || $onLeave || $day?->clock_in_at || $day?->status) {
                    return;
                }

                $user->notify(new HrNotification(
                    'You forgot to clock in',
                    "Your shift started at {$shift->starts_at->format('g:i A')}. Clock in now if you're working.",
                    route('attendance.index'),
                    'clock',
                ));
                $user->approvers()->each(fn (User $manager) => $manager->notify(new HrNotification(
                    "{$user->name} hasn't clocked in",
                    "Their shift started at {$shift->starts_at->format('g:i A')}. Start it for them or mark them absent from Home.",
                    route('dashboard'),
                    'warning',
                )));
                $sent['clock_in']++;
            });

        AttendanceDay::query()
            ->with('user')
            ->whereNotNull('clock_in_at')
            ->whereNull('clock_out_at')
            ->whereNull('clock_out_reminded_at')
            ->each(function (AttendanceDay $day) use (&$sent) {
                $end = $this->scheduledEnd($day);

                if ($end->lessThan($day->clock_in_at) || $end->copy()->addMinutes(30)->isFuture()) {
                    return;
                }

                $day->update(['clock_out_reminded_at' => now()]);
                $day->user?->notify(new HrNotification(
                    'You forgot to clock out',
                    "Your shift ended at {$end->format('g:i A')} and you're still clocked in. Clock out now if you've finished.",
                    route('attendance.index'),
                    'clock',
                ));
                $sent['clock_out']++;
            });

        return $sent;
    }

    /**
     * A manager sets a day's times by hand. Only the last 7 days can be changed.
     */
    public function editDay(User $user, CarbonInterface $date, string $clockIn, ?string $clockOut, int $breakMinutes, User $by): AttendanceDay
    {
        if (! AttendanceDay::isEditableDate($date)) {
            throw ValidationException::withMessages(['date' => 'Days older than '.AttendanceDay::EDITABLE_DAYS.' days are locked and can no longer be changed.']);
        }

        $clockInAt = $date->copy()->setTimeFromTimeString($clockIn);
        $clockOutAt = $clockOut ? $date->copy()->setTimeFromTimeString($clockOut) : null;

        if ($clockOutAt && $clockOutAt->lessThanOrEqualTo($clockInAt)) {
            $clockOutAt = $clockOutAt->addDay();
        }

        if ($clockInAt->isFuture() || $clockOutAt?->isFuture()) {
            throw ValidationException::withMessages(['clock_in' => 'Times cannot be later than now.']);
        }

        if ($clockOutAt && $breakMinutes * 60 >= $clockInAt->diffInSeconds($clockOutAt)) {
            throw ValidationException::withMessages(['break_minutes' => 'The break is longer than the shift.']);
        }

        $this->guardAgainstUnscheduledShift($user->id, $clockInAt, $clockOutAt ?? now());

        return DB::transaction(function () use ($user, $date, $clockInAt, $clockOutAt, $breakMinutes, $by) {
            $day = AttendanceDay::query()->with('activeBreak')->where('user_id', $user->id)->whereDate('work_date', $date)->lockForUpdate()->first()
                ?? new AttendanceDay(['user_id' => $user->id, 'work_date' => $date->copy()->startOfDay()]);

            if ($clockOutAt && $day->activeBreak) {
                $day->activeBreak->update(['ended_at' => $clockOutAt]);
            }

            $lateMinutes = $this->lateMinutes($clockInAt, $user->id);
            $day->fill([
                'clock_in_at' => $clockInAt,
                'clock_out_at' => $clockOutAt,
                'break_seconds' => $breakMinutes * 60,
                'worked_seconds' => $clockOutAt ? max(0, (int) $clockInAt->diffInSeconds($clockOutAt) - $breakMinutes * 60) : 0,
                'is_late' => $lateMinutes > 0,
                'late_minutes' => $lateMinutes,
                'auto_closed' => false,
                'status' => null,
                'updated_by' => $by->id,
            ])->save();

            ActivityLog::record('attendance.edited', $day, ['on_behalf_of' => $user->id]);

            return $day;
        });
    }

    /**
     * The open shift a manager may end: started within the last 7 days.
     */
    public function openDayFor(User $user): ?AttendanceDay
    {
        return AttendanceDay::query()
            ->where('user_id', $user->id)
            ->whereNotNull('clock_in_at')
            ->whereNull('clock_out_at')
            ->whereDate('work_date', '>=', today()->subDays(AttendanceDay::EDITABLE_DAYS - 1))
            ->latest('work_date')
            ->first();
    }

    /**
     * Recalculate a day after an approved correction.
     */
    public function recalculate(AttendanceDay $day): void
    {
        if ($day->clock_in_at && $day->clock_out_at) {
            $this->guardAgainstUnscheduledShift($day->user_id, $day->clock_in_at, $day->clock_out_at);
            $elapsed = (int) $day->clock_in_at->diffInSeconds($day->clock_out_at);
            $day->worked_seconds = max(0, $elapsed - $day->break_seconds);
            $lateMinutes = $this->lateMinutes($day->clock_in_at, $day->user_id, $day->work_date);
            $day->is_late = $lateMinutes > 0;
            $day->late_minutes = $lateMinutes;
            $day->save();
        }
    }

    /**
     * Minutes late, counted from the start of the person's scheduled shift that day,
     * or from the company start time when they had no shift. The grace period only decides
     * whether it counts as late.
     */
    public function lateMinutes(CarbonInterface $clockIn, ?int $userId = null, ?CarbonInterface $workDate = null): int
    {
        $shift = $userId ? $this->scheduledShift($userId, $clockIn, $workDate) : null;

        if ($shift) {
            $start = $shift->starts_at;
        } else {
            [$hour, $minute] = array_map('intval', explode(':', (string) Setting::get('work_start')));
            $start = $clockIn->copy()->setTime($hour, $minute);
        }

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

    /**
     * Close at the scheduled end (never before clock-in, never in the future). Returns the time used.
     */
    private function autoClose(AttendanceDay $day): CarbonInterface
    {
        $at = $this->scheduledEnd($day);
        $at = $at->lessThan($day->clock_in_at) ? $day->clock_in_at : $at;
        $at = $at->isFuture() ? now() : $at;

        $this->closeDay($day, $at, true);

        return $at;
    }

    /**
     * Starting a new day closes any earlier day that was left open, at its scheduled end.
     */
    private function closeEarlierOpenDays(User $user): void
    {
        AttendanceDay::query()
            ->with('activeBreak')
            ->where('user_id', $user->id)
            ->whereNotNull('clock_in_at')
            ->whereNull('clock_out_at')
            ->whereDate('work_date', '<', today())
            ->lockForUpdate()
            ->get()
            ->each(fn (AttendanceDay $day) => $this->autoClose($day));
    }

    private function closeBreak(AttendanceDay $day, CarbonInterface $at): void
    {
        $break = $day->activeBreak;
        $break->update(['ended_at' => $at]);
        $day->increment('break_seconds', (int) $break->started_at->diffInSeconds($at));
    }

    /**
     * The open day to act on. Managers can act on shifts started in the last 7 days.
     */
    private function lockedOpenDay(User $user, ?User $by = null): AttendanceDay
    {
        $day = AttendanceDay::query()
            ->with('activeBreak')
            ->where('user_id', $user->id)
            ->whereNotNull('clock_in_at')
            ->whereNull('clock_out_at')
            ->when($by, fn ($query) => $query->whereDate('work_date', '>=', today()->subDays(AttendanceDay::EDITABLE_DAYS - 1)))
            ->latest('work_date')
            ->lockForUpdate()
            ->first();

        if (! $day) {
            throw ValidationException::withMessages(['attendance' => $by ? "{$user->name} has no open shift in the last ".AttendanceDay::EDITABLE_DAYS.' days.' : 'You are not clocked in.']);
        }

        return $day;
    }

    /**
     * Timecard hours may not cover the same time as an unscheduled shift, or it would be paid twice.
     */
    private function guardAgainstUnscheduledShift(int $userId, CarbonInterface $from, CarbonInterface $to): void
    {
        if (UnscheduledShift::query()->where('user_id', $userId)->overlapping($from, $to)->exists()) {
            throw ValidationException::withMessages(['attendance' => 'These times overlap with an unscheduled shift. End or reject that shift first.']);
        }
    }

    public function guardIpAddress(?string $ipAddress, string $workMode): void
    {
        $allowed = array_filter(array_map('trim', explode(',', (string) Setting::get('restrict_clock_in_ips'))));

        if ($workMode === 'office' && $allowed !== [] && ! in_array($ipAddress, $allowed, true)) {
            throw ValidationException::withMessages(['attendance' => 'Office clock-in is only allowed from the office network. Choose "Remote" if you are working from elsewhere.']);
        }
    }
}
