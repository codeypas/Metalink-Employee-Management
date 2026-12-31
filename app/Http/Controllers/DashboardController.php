<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\AttendanceDay;
use App\Models\Department;
use App\Models\Expense;
use App\Models\Holiday;
use App\Models\Kudo;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Project;
use App\Models\Shift;
use App\Models\ShiftSwap;
use App\Models\Task;
use App\Models\TimeCorrection;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\LeaveService;
use App\Services\PerformanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private AttendanceService $attendance,
        private LeaveService $leave,
        private PerformanceService $performance,
    ) {}

    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $shared = $this->personalData($user);

        if (! $user->isManager()) {
            return view('dashboard.employee', $shared);
        }

        return view('dashboard.admin', [...$shared, ...$this->managerData($user)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function personalData(User $user): array
    {
        $monthStart = now()->startOfMonth()->toDateString();
        $monthDays = AttendanceDay::query()
            ->where('user_id', $user->id)
            ->where('work_date', '>=', $monthStart)
            ->get(['is_late', 'worked_seconds', 'clock_in_at']);

        $balances = LeaveType::query()->where('is_active', true)->where('yearly_quota', '>', 0)->get()
            ->map(fn (LeaveType $type) => $this->leave->balanceFor($user, $type)->setRelation('leaveType', $type));

        return [
            'user' => $user,
            'today' => $this->attendance->openDay($user) ?? $this->attendance->today($user),
            'myTasks' => Task::query()
                ->with('project:id,name')
                ->where('assignee_id', $user->id)
                ->where('status', '!=', 'done')
                ->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'medium' then 2 else 3 end")
                ->orderBy('due_date')
                ->limit(6)
                ->get(),
            'myProjects' => $user->projects()->with('tasks:id,project_id,status,estimated_hours,due_date')->where('status', 'active')->limit(4)->get(),
            'balances' => $balances,
            'holidays' => Holiday::query()->whereDate('date', '>=', today())->orderBy('date')->limit(3)->get(),
            'nextShifts' => Shift::query()->where('user_id', $user->id)->where('is_published', true)->where('ends_at', '>=', now())->orderBy('starts_at')->limit(3)->get(),
            'monthSummary' => [
                'present' => $monthDays->whereNotNull('clock_in_at')->count(),
                'late' => $monthDays->where('is_late', true)->count(),
                'hours' => round($monthDays->sum('worked_seconds') / 3600, 1),
            ],
            'score' => $this->performance->monthlyScore($user),
            'announcements' => Announcement::query()->visibleTo($user)->with('author:id,name,avatar_path')->orderByDesc('is_pinned')->latest()->limit(3)->get(),
            'kudos' => Kudo::query()->with('sender:id,name,avatar_path')->where('to_user_id', $user->id)->latest()->limit(3)->get(),
            'pendingLeave' => LeaveRequest::query()->where('user_id', $user->id)->where('status', 'pending')->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function managerData(User $user): array
    {
        $team = User::query()->managedBy($user)->active()->with('department:id,name,color')->orderBy('name')->get();
        $teamIds = $team->pluck('id');
        $others = $teamIds->reject(fn (int $id) => $id === $user->id);

        $todayRecords = AttendanceDay::query()->with('activeBreak')->whereIn('user_id', $teamIds)->whereDate('work_date', today())->get()->keyBy('user_id');
        $onLeave = LeaveRequest::query()->with('user:id,name,avatar_path', 'leaveType:id,name,color')->whereIn('user_id', $teamIds)->where('status', 'approved')->overlapping(today()->toDateString(), today()->toDateString())->get();
        $onLeaveIds = $onLeave->pluck('user_id');

        $board = $team->map(fn (User $member) => [
            'user' => $member,
            'record' => $todayRecords->get($member->id),
            'status' => match (true) {
                $onLeaveIds->contains($member->id) => 'leave',
                $todayRecords->get($member->id)?->isOnBreak() ?? false => 'break',
                $todayRecords->get($member->id)?->isOpen() ?? false => 'working',
                $todayRecords->get($member->id)?->clock_out_at !== null => 'done',
                default => 'absent',
            },
        ]);

        $departments = Department::query()
            ->when(! $user->isAdmin(), fn ($query) => $query->whereKey($user->department_id))
            ->withCount(['users as headcount' => fn ($query) => $query->where('status', 'active')])
            ->get()
            ->map(function (Department $department) use ($team, $todayRecords) {
                $memberIds = $team->where('department_id', $department->id)->pluck('id');
                $department->present_today = $todayRecords->whereIn('user_id', $memberIds)->whereNotNull('clock_in_at')->count();
                $department->open_tasks = Task::query()->whereIn('assignee_id', $memberIds)->where('status', '!=', 'done')->count();
                $department->overdue_tasks = Task::query()->whereIn('assignee_id', $memberIds)->where('status', '!=', 'done')->whereDate('due_date', '<', today())->count();

                return $department;
            });

        $trendStart = CarbonImmutable::today()->subDays(13);
        $trend = AttendanceDay::query()
            ->whereIn('user_id', $teamIds)
            ->whereBetween('work_date', [$trendStart->toDateString(), today()->toDateString()])
            ->whereNotNull('clock_in_at')
            ->selectRaw('work_date, count(*) as present, sum(case when is_late then 1 else 0 end) as late')
            ->groupBy('work_date')
            ->get()
            ->keyBy(fn ($row) => CarbonImmutable::parse($row->work_date)->toDateString());

        $trendLabels = [];
        $trendPresent = [];
        $trendLate = [];
        for ($date = $trendStart; $date->lte(today()); $date = $date->addDay()) {
            $trendLabels[] = $date->format('M j');
            $trendPresent[] = (int) ($trend[$date->toDateString()]->present ?? 0);
            $trendLate[] = (int) ($trend[$date->toDateString()]->late ?? 0);
        }

        return [
            'board' => $board,
            'live' => [
                'team' => $team->count(),
                'working' => $board->where('status', 'working')->count(),
                'break' => $board->where('status', 'break')->count(),
                'late' => $todayRecords->where('is_late', true)->count(),
                'leave' => $onLeave->count(),
                'absent' => $board->where('status', 'absent')->count(),
            ],
            'approvalCount' => LeaveRequest::query()->whereIn('user_id', $others)->where('status', 'pending')->count()
                + TimeCorrection::query()->whereIn('user_id', $others)->where('status', 'pending')->count()
                + ShiftSwap::query()->whereIn('requester_id', $others)->where('status', 'pending')->count(),
            'expenseCount' => Expense::query()->whereIn('user_id', $others)->where('status', 'pending')->count(),
            'departments' => $departments,
            'projects' => Project::query()
                ->with(['tasks:id,project_id,status,estimated_hours,due_date', 'owner:id,name,avatar_path'])
                ->when(! $user->isAdmin(), fn ($query) => $query->where('department_id', $user->department_id))
                ->whereIn('status', ['active', 'planned', 'on_hold'])
                ->orderBy('due_date')
                ->limit(6)
                ->get(),
            'onLeave' => $onLeave,
            'weekOff' => LeaveRequest::query()->with('user:id,name,avatar_path', 'leaveType:id,name,color')->whereIn('user_id', $teamIds)->where('status', 'approved')
                ->overlapping(today()->toDateString(), today()->addDays(7)->toDateString())->orderBy('start_date')->limit(6)->get(),
            'overdueTasks' => Task::query()->with('assignee:id,name,avatar_path')->whereIn('assignee_id', $teamIds)->where('status', '!=', 'done')->whereDate('due_date', '<', today())->orderBy('due_date')->limit(5)->get(),
            'trend' => ['labels' => $trendLabels, 'present' => $trendPresent, 'late' => $trendLate],
        ];
    }
}
