<?php

namespace App\Services;

use App\Models\AttendanceDay;
use App\Models\DailyReport;
use App\Models\PerformanceReview;
use App\Models\Setting;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;

/**
 * Monthly performance score out of 100, built from recorded activity and the latest manager rating.
 */
class PerformanceService
{
    /**
     * @return array{total: int, components: array<string, array{label: string, value: int, weight: int}>, stats: array<string, int|float>}
     */
    public function monthlyScore(User $user, ?CarbonImmutable $month = null): array
    {
        $month ??= CarbonImmutable::now()->startOfMonth();
        $from = $month->startOfMonth();
        $to = $month->endOfMonth()->min(CarbonImmutable::now()->endOfDay());

        $tasks = Task::query()
            ->where('assignee_id', $user->id)
            ->whereBetween('due_date', [$from->toDateString(), $to->toDateString()])
            ->get(['status', 'due_date', 'completed_at']);

        $done = $tasks->where('status', 'done');
        $onTime = $done->filter(fn (Task $task) => $task->completed_at && $task->completed_at->lessThanOrEqualTo($task->due_date->endOfDay()));

        $workingDays = $this->workingDaysBetween($from, $to);
        $attendance = AttendanceDay::query()
            ->where('user_id', $user->id)
            ->whereBetween('work_date', [$from->toDateString(), $to->toDateString()])
            ->whereNotNull('clock_in_at')
            ->get(['is_late', 'break_seconds']);

        $allowance = Setting::breakAllowanceSeconds();
        $punctualDays = $attendance->filter(fn (AttendanceDay $day) => ! $day->is_late && $day->break_seconds <= $allowance)->count();

        $reports = DailyReport::query()
            ->where('user_id', $user->id)
            ->whereBetween('report_date', [$from->toDateString(), $to->toDateString()])
            ->count();

        $rating = PerformanceReview::query()->where('user_id', $user->id)->latest()->value('overall');

        $values = [
            'task_completion' => $tasks->isEmpty() ? 100 : (int) round($done->count() / $tasks->count() * 100),
            'on_time_delivery' => $done->isEmpty() ? ($tasks->isEmpty() ? 100 : 0) : (int) round($onTime->count() / $done->count() * 100),
            'attendance' => $workingDays === 0 ? 100 : (int) round(min(1, $punctualDays / $workingDays) * 100),
            'daily_reports' => $attendance->isEmpty() ? 100 : (int) round(min(1, $reports / $attendance->count()) * 100),
            'manager_rating' => $rating ? (int) round($rating / 5 * 100) : 60,
        ];

        $labels = [
            'task_completion' => 'Task completion',
            'on_time_delivery' => 'On-time delivery',
            'attendance' => 'Attendance and punctuality',
            'daily_reports' => 'Daily reports',
            'manager_rating' => 'Manager rating',
        ];

        $weights = config('hr.score_weights');
        $components = [];
        $total = 0;

        foreach ($values as $key => $value) {
            $components[$key] = ['label' => $labels[$key], 'value' => $value, 'weight' => $weights[$key]];
            $total += $value * $weights[$key] / 100;
        }

        return [
            'total' => (int) round($total),
            'components' => $components,
            'stats' => [
                'tasks_assigned' => $tasks->count(),
                'tasks_done' => $done->count(),
                'tasks_on_time' => $onTime->count(),
                'days_present' => $attendance->count(),
                'working_days' => $workingDays,
                'reports' => $reports,
                'rating' => $rating ?? 0,
            ],
        ];
    }

    public function workingDaysBetween(CarbonImmutable $from, CarbonImmutable $to): int
    {
        if ($to->lessThan($from)) {
            return 0;
        }

        $weekend = Setting::weekendDays();
        $count = 0;

        foreach (CarbonPeriod::create($from->startOfDay(), $to->startOfDay()) as $date) {
            if (! in_array($date->dayOfWeek, $weekend, true)) {
                $count++;
            }
        }

        return $count;
    }
}
