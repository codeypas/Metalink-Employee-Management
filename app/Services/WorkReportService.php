<?php

namespace App\Services;

use App\Models\AttendanceDay;
use App\Models\UnscheduledShift;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * One person's hours and gross pay for a period: normal timecards plus approved unscheduled shifts.
 */
class WorkReportService
{
    /**
     * @return array{rows: Collection<int, array<string, mixed>>, days: int, regular_seconds: int, unscheduled_seconds: int, break_seconds: int, worked_seconds: int, amount: float, rate: float, unapproved_timecards: int, open_timecards: int, pending_unscheduled: int}
     */
    public function build(User $person, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rate = (float) $person->hourly_rate;
        $timecards = AttendanceDay::query()->where('user_id', $person->id)->betweenDates('work_date', $from, $to)
            ->where(fn ($query) => $query->whereNotNull('clock_in_at')->orWhereNotNull('status'))->get();
        $unscheduled = UnscheduledShift::query()->where('user_id', $person->id)->betweenDates('started_at', $from, $to)
            ->where('status', '!=', 'rejected')->get();
        $approved = $unscheduled->where('status', 'approved');

        $rows = $timecards
            ->map(fn (AttendanceDay $day) => $this->row($day->work_date, $day->clock_in_at, $day->clock_out_at, $day, $day->markedStatusLabel() ?? 'Regular', $rate))
            ->toBase()
            ->concat($approved->map(fn (UnscheduledShift $shift) => $this->row($shift->started_at, $shift->started_at, $shift->ended_at, $shift, 'Unscheduled', $rate)))
            ->sortBy(fn (array $row) => ($row['start'] ?? $row['date'])->timestamp)
            ->values();

        return [
            'rows' => $rows,
            'days' => $rows->whereNotNull('start')->unique(fn (array $row) => $row['date']->toDateString())->count(),
            'regular_seconds' => (int) $timecards->sum('worked_seconds'),
            'unscheduled_seconds' => (int) $approved->sum('worked_seconds'),
            'break_seconds' => (int) $rows->sum('break_seconds'),
            'worked_seconds' => (int) $rows->sum('worked_seconds'),
            'amount' => round($rows->sum('amount'), 2),
            'rate' => $rate,
            'unapproved_timecards' => $timecards->whereNotNull('clock_out_at')->where('approval_status', 'pending')->count(),
            'open_timecards' => $timecards->filter->isOpen()->count(),
            'pending_unscheduled' => $unscheduled->where('status', 'pending')->count(),
        ];
    }

    /**
     * @return array{date: CarbonInterface, start: ?CarbonInterface, end: ?CarbonInterface, break_seconds: int, worked_seconds: int, type: string, amount: float}
     */
    private function row(CarbonInterface $date, ?CarbonInterface $start, ?CarbonInterface $end, AttendanceDay|UnscheduledShift $record, string $type, float $rate): array
    {
        return [
            'date' => $date,
            'start' => $start,
            'end' => $end,
            'break_seconds' => $record->break_seconds,
            'worked_seconds' => $record->worked_seconds,
            'type' => $type,
            'amount' => Money::forTime($record->worked_seconds, $rate),
        ];
    }
}
