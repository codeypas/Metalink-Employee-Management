<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Holiday;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\HrNotification;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Leave days, balances and the approval workflow.
 */
class LeaveService
{
    /**
     * Working days in a range: weekends and company holidays are skipped.
     */
    public function workingDays(string $start, string $end, ?string $halfDay = null): float
    {
        $from = CarbonImmutable::parse($start)->startOfDay();
        $to = CarbonImmutable::parse($end)->startOfDay();

        if ($to->lessThan($from)) {
            return 0;
        }

        $weekend = Setting::weekendDays();
        $holidays = Holiday::query()
            ->betweenDates('date', $from, $to)
            ->where('is_optional', false)
            ->pluck('date')
            ->map(fn ($date) => $date->toDateString())
            ->all();

        $days = 0;

        foreach (CarbonPeriod::create($from, $to) as $date) {
            if (! in_array($date->dayOfWeek, $weekend, true) && ! in_array($date->toDateString(), $holidays, true)) {
                $days++;
            }
        }

        if ($halfDay && $from->equalTo($to) && $days === 1) {
            return 0.5;
        }

        return (float) $days;
    }

    public function balanceFor(User $user, LeaveType $type, ?int $year = null): LeaveBalance
    {
        return LeaveBalance::query()->firstOrCreate(
            ['user_id' => $user->id, 'leave_type_id' => $type->id, 'year' => $year ?? now()->year],
            ['allocated' => $type->yearly_quota, 'used' => 0],
        );
    }

    /**
     * @param  array{leave_type_id: int, start_date: string, end_date: string, half_day?: string|null, reason?: string|null, attachment_path?: string|null}  $data
     */
    public function submit(User $user, array $data): LeaveRequest
    {
        $type = LeaveType::query()->findOrFail($data['leave_type_id']);
        $days = $this->workingDays($data['start_date'], $data['end_date'], $data['half_day'] ?? null);

        if ($days <= 0) {
            throw ValidationException::withMessages(['start_date' => 'The selected dates contain no working days.']);
        }

        $overlap = LeaveRequest::query()
            ->where('user_id', $user->id)
            ->active()
            ->overlapping($data['start_date'], $data['end_date'])
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages(['start_date' => 'You already have leave booked on some of these dates.']);
        }

        if ($type->isLimited()) {
            $balance = $this->balanceFor($user, $type, CarbonImmutable::parse($data['start_date'])->year);
            $pending = (float) LeaveRequest::query()
                ->where('user_id', $user->id)
                ->where('leave_type_id', $type->id)
                ->where('status', 'pending')
                ->sum('days');

            if ($days > $balance->remaining() - $pending) {
                throw ValidationException::withMessages([
                    'leave_type_id' => sprintf('Not enough %s balance: %s days left (including pending requests), %s requested.', $type->name, max(0, $balance->remaining() - $pending), $days),
                ]);
            }
        }

        $request = LeaveRequest::query()->create([
            'user_id' => $user->id,
            'leave_type_id' => $type->id,
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'half_day' => $data['half_day'] ?? null,
            'days' => $days,
            'reason' => $data['reason'] ?? null,
            'attachment_path' => $data['attachment_path'] ?? null,
            'status' => 'pending',
        ]);

        ActivityLog::record('leave.requested', $request);

        $user->approvers()->each(fn (User $approver) => $approver->notify(new HrNotification(
            'New leave request',
            "{$user->name} requested {$days} day(s) of {$type->name}.",
            route('leave.approvals'),
            'calendar',
        )));

        return $request;
    }

    public function approve(LeaveRequest $request, User $approver, ?string $note = null): void
    {
        $this->guardDecision($request, $approver);

        DB::transaction(function () use ($request, $approver, $note) {
            $this->lockPending($request);

            if ($request->leaveType->isLimited()) {
                $balanceId = $this->balanceFor($request->user, $request->leaveType, $request->start_date->year)->id;
                $balance = LeaveBalance::query()->whereKey($balanceId)->lockForUpdate()->firstOrFail();

                if ($request->days > $balance->remaining()) {
                    throw ValidationException::withMessages(['leave' => 'The employee no longer has enough balance for this request.']);
                }

                $balance->increment('used', $request->days);
            }

            $request->update([
                'status' => 'approved',
                'approver_id' => $approver->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ]);
        });

        ActivityLog::record('leave.approved', $request);
        $request->user->notify(new HrNotification(
            'Leave approved',
            "Your {$request->leaveType->name} from {$request->start_date->format('M j')} to {$request->end_date->format('M j')} was approved.",
            route('leave.index'),
            'check',
        ));
    }

    public function reject(LeaveRequest $request, User $approver, ?string $note = null): void
    {
        $this->guardDecision($request, $approver);

        DB::transaction(function () use ($request, $approver, $note) {
            $this->lockPending($request);

            $request->update([
                'status' => 'rejected',
                'approver_id' => $approver->id,
                'decided_at' => now(),
                'decision_note' => $note,
            ]);
        });

        ActivityLog::record('leave.rejected', $request);
        $request->user->notify(new HrNotification(
            'Leave rejected',
            "Your {$request->leaveType->name} request was rejected".($note ? ": {$note}" : '.'),
            route('leave.index'),
            'x',
        ));
    }

    /**
     * Employees may cancel pending requests, or approved ones that have not started.
     */
    public function cancel(LeaveRequest $request, User $user): void
    {
        if ($request->user_id !== $user->id) {
            abort(403);
        }

        $refund = $request->status === 'approved';

        if (! $request->isPending() && ! ($refund && $request->start_date->isFuture())) {
            throw ValidationException::withMessages(['leave' => 'This request can no longer be cancelled.']);
        }

        DB::transaction(function () use ($request, $refund) {
            if ($refund && $request->leaveType->isLimited()) {
                $this->balanceFor($request->user, $request->leaveType, $request->start_date->year)
                    ->decrement('used', $request->days);
            }

            $request->update(['status' => 'cancelled']);
        });

        ActivityLog::record('leave.cancelled', $request);
    }

    /**
     * Locks the request row and makes sure nobody decided it in the meantime.
     */
    private function lockPending(LeaveRequest $request): void
    {
        $current = LeaveRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

        if (! $current->isPending()) {
            throw ValidationException::withMessages(['leave' => 'This request has already been decided.']);
        }

        $request->setRawAttributes($current->getAttributes(), true);
    }

    private function guardDecision(LeaveRequest $request, User $approver): void
    {
        if (! $approver->canManage($request->user)) {
            abort(403, 'You cannot decide leave for this employee.');
        }

        if (! $request->isPending()) {
            throw ValidationException::withMessages(['leave' => 'This request has already been decided.']);
        }
    }

    /**
     * Time off requests this manager can decide, with who else is off then and each person's balance.
     *
     * @return array{leaveRequests: Collection<int, LeaveRequest>, overlaps: Collection<int, Collection<int, string>>, balances: Collection<int, float|null>}
     */
    public function awaitingDecisionBy(User $manager): array
    {
        $leaveRequests = LeaveRequest::query()
            ->with('user.department', 'leaveType')
            ->whereIn('user_id', User::query()->managedBy($manager)->whereKeyNot($manager->id)->select('id'))
            ->where('status', 'pending')
            ->orderBy('start_date')
            ->get()
            ->filter(fn (LeaveRequest $request) => $manager->canManage($request->user));

        return [
            'leaveRequests' => $leaveRequests,
            'overlaps' => $leaveRequests->mapWithKeys(fn (LeaveRequest $leave) => [
                $leave->id => LeaveRequest::query()
                    ->with('user:id,name')
                    ->whereKeyNot($leave->id)
                    ->where('status', 'approved')
                    ->whereHas('user', fn ($query) => $query->where('department_id', $leave->user->department_id))
                    ->overlapping($leave->start_date->toDateString(), $leave->end_date->toDateString())
                    ->get()
                    ->pluck('user.name'),
            ]),
            'balances' => $leaveRequests->mapWithKeys(fn (LeaveRequest $leave) => [
                $leave->id => $leave->leaveType->isLimited() ? $this->balanceFor($leave->user, $leave->leaveType, $leave->start_date->year)->remaining() : null,
            ]),
        ];
    }
}
