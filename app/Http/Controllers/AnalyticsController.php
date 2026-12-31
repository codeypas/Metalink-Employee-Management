<?php

namespace App\Http\Controllers;

use App\Models\AttendanceDay;
use App\Models\Department;
use App\Models\LeaveRequest;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\Task;
use App\Models\UnscheduledShift;
use App\Models\User;
use App\Services\PerformanceService;
use App\Support\DateInput;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class AnalyticsController extends Controller
{
    public function __construct(private PerformanceService $performance) {}

    public function __invoke(Request $request): View
    {
        $viewer = $request->user();
        $month = DateInput::month($request->input('month'));
        $from = $month->startOfMonth();
        $to = $month->endOfMonth()->min(CarbonImmutable::now()->endOfDay());

        $team = User::query()->managedBy($viewer)->active()->get(['id', 'name', 'department_id', 'hourly_rate', 'avatar_path', 'job_title']);
        $teamIds = $team->pluck('id');
        $workingDays = max(1, $this->performance->workingDaysBetween($from, $to));
        $allowance = Setting::breakAllowanceSeconds();

        $attendance = AttendanceDay::query()
            ->whereIn('user_id', $teamIds)
            ->betweenDates('work_date', $from, $to)
            ->whereNotNull('clock_in_at')
            ->get(['user_id', 'work_date', 'is_late', 'worked_seconds', 'break_seconds']);

        $rates = $team->pluck('hourly_rate', 'id');
        $unscheduled = UnscheduledShift::query()->whereIn('user_id', $teamIds)->where('status', 'approved')->betweenDates('started_at', $from, $to)->get(['user_id', 'worked_seconds']);
        $costs = $attendance->toBase()->concat($unscheduled)
            ->groupBy('user_id')
            ->map(fn ($records, int $userId) => $records->sum(fn ($record) => Money::forTime($record->worked_seconds, (float) ($rates[$userId] ?? 0))));

        $shifts = Shift::query()->with('user:id,hourly_rate')->whereIn('user_id', $teamIds)->whereBetween('starts_at', [$from, $month->endOfMonth()])->get();

        $tasksDone = Task::query()->whereIn('assignee_id', $teamIds)->whereBetween('completed_at', [$from, $to])->count();
        $overdue = Task::query()->whereIn('assignee_id', $teamIds)->where('status', '!=', 'done')->whereDate('due_date', '<', today())->count();

        $leave = LeaveRequest::query()->with('leaveType:id,name,color')->whereIn('user_id', $teamIds)->where('status', 'approved')
            ->overlapping($from->toDateString(), $month->endOfMonth()->toDateString())->get();

        // Daily attendance series
        $daily = ['labels' => [], 'present' => [], 'late' => []];
        $byDate = $attendance->groupBy(fn (AttendanceDay $day) => $day->work_date->toDateString());
        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            $daily['labels'][] = $date->format('j');
            $daily['present'][] = $byDate->get($date->toDateString())?->count() ?? 0;
            $daily['late'][] = $byDate->get($date->toDateString())?->where('is_late', true)->count() ?? 0;
        }

        // Department comparison
        $departments = Department::query()->when(! $viewer->isAdmin(), fn ($q) => $q->whereKey($viewer->department_id))->orderBy('name')->get(['id', 'name', 'color']);
        $byDepartment = $departments->map(function (Department $department) use ($team, $attendance, $workingDays, $shifts, $costs) {
            $ids = $team->where('department_id', $department->id)->pluck('id');
            $records = $attendance->whereIn('user_id', $ids);

            return [
                'name' => $department->name,
                'color' => $department->color,
                'attendance_rate' => $ids->isEmpty() ? 0 : round($records->count() / ($ids->count() * $workingDays) * 100),
                'avg_hours' => $records->isEmpty() ? 0 : round($records->avg('worked_seconds') / 3600, 1),
                'scheduled_cost' => round($shifts->whereIn('user_id', $ids)->sum(fn (Shift $shift) => $shift->cost())),
                'actual_cost' => round($costs->only($ids)->sum()),
            ];
        });

        // Weekly task throughput, last 8 weeks
        $throughput = ['labels' => [], 'created' => [], 'done' => []];
        for ($week = CarbonImmutable::now()->startOfWeek()->subWeeks(7); $week->lte(now()); $week = $week->addWeek()) {
            $end = $week->endOfWeek();
            $throughput['labels'][] = $week->format('M j');
            $throughput['created'][] = Task::query()->whereIn('assignee_id', $teamIds)->whereBetween('created_at', [$week, $end])->count();
            $throughput['done'][] = Task::query()->whereIn('assignee_id', $teamIds)->whereBetween('completed_at', [$week, $end])->count();
        }

        $leaveByType = $leave->groupBy('leave_type_id')->map(fn ($requests) => [
            'name' => $requests->first()->leaveType->name,
            'color' => $requests->first()->leaveType->color,
            'days' => $requests->sum('days'),
        ])->values();

        $scores = $team->map(fn (User $member) => [
            'user' => $member,
            'total' => Cache::remember("score:{$member->id}:{$month->format('Y-m')}", now()->addMinutes(10), fn () => $this->performance->monthlyScore($member, $month))['total'],
        ])->sortByDesc('total')->values();

        return view('analytics.index', [
            'month' => $month,
            'kpis' => [
                'attendance_rate' => $teamIds->isEmpty() ? 0 : round($attendance->count() / ($teamIds->count() * $workingDays) * 100),
                'avg_hours' => $attendance->isEmpty() ? 0 : round($attendance->avg('worked_seconds') / 3600, 1),
                'late' => $attendance->where('is_late', true)->count(),
                'overruns' => $attendance->filter(fn (AttendanceDay $day) => $day->break_seconds > $allowance)->count(),
                'leave_days' => $leave->sum('days'),
                'tasks_done' => $tasksDone,
                'overdue' => $overdue,
                'actual_cost' => round($costs->sum()),
                'scheduled_cost' => round($shifts->sum(fn (Shift $shift) => $shift->cost())),
                'headcount' => $team->count(),
            ],
            'daily' => $daily,
            'byDepartment' => $byDepartment,
            'throughput' => $throughput,
            'leaveByType' => $leaveByType,
            'topPerformers' => $scores->take(5),
            'needsAttention' => $scores->reverse()->take(5)->values(),
            'currency' => Setting::get('currency'),
        ]);
    }
}
