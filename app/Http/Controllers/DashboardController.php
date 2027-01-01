<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\AttendanceDay;
use App\Models\Expense;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Project;
use App\Models\Shift;
use App\Models\ShiftSwap;
use App\Models\Task;
use App\Models\UnscheduledShift;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\LeaveService;
use App\Services\UnscheduledShiftService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        private AttendanceService $attendance,
        private LeaveService $leave,
        private UnscheduledShiftService $unscheduled,
    ) {}

    public function __invoke(Request $request): View
    {
        $user = $request->user();
        $clock = $this->attendance->clock($user);
        $shared = [
            'user' => $user,
            'today' => $clock['day'],
            'clock' => $clock,
            'clockShifts' => $this->unscheduled->onClock($user),
            'todayShifts' => $this->todayShifts(),
            'announcements' => Announcement::query()->visibleTo($user)->with('author:id,name,avatar_path')->orderByDesc('is_pinned')->latest()->limit(3)->get(),
        ];

        return $user->isManager()
            ? view('dashboard.manager', [...$shared, ...$this->managerData($user)])
            : view('dashboard.employee', [...$shared, ...$this->employeeData($user)]);
    }

    /**
     * Everyone's published shifts that touch today, including overnight ones, earliest first.
     *
     * @return Collection<int, Shift>
     */
    private function todayShifts(): Collection
    {
        return Shift::query()
            ->with('user:id,name,avatar_path,job_title')
            ->whereHas('user', fn ($query) => $query->active())
            ->where('is_published', true)
            ->where('starts_at', '<', today()->addDay())
            ->where('ends_at', '>', today())
            ->orderBy('starts_at')
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function employeeData(User $user): array
    {
        $monthDays = AttendanceDay::query()
            ->with('activeBreak')
            ->where('user_id', $user->id)
            ->whereDate('work_date', '>=', now()->startOfMonth())
            ->get();

        $monthUnscheduled = $this->approvedUnscheduled($user, now()->startOfMonth(), now());

        $balances = LeaveType::query()->where('is_active', true)->where('yearly_quota', '>', 0)->get()
            ->map(fn (LeaveType $type) => $this->leave->balanceFor($user, $type)->setRelation('leaveType', $type));

        return [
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
            'pendingShiftIds' => ShiftSwap::query()->where('requester_id', $user->id)->where('status', 'pending')->pluck('shift_id'),
            'colleagues' => $user->department_id ? User::query()->active()->where('department_id', $user->department_id)->whereKeyNot($user->id)->orderBy('name')->pluck('name', 'id') : collect(),
            'monthSummary' => [
                'present' => $monthDays->whereNotNull('clock_in_at')->map(fn (AttendanceDay $day) => $day->work_date->toDateString())
                    ->concat($monthUnscheduled->map(fn (UnscheduledShift $shift) => $shift->started_at->toDateString()))->unique()->count(),
                'late' => $monthDays->where('is_late', true)->count(),
                'late_minutes' => (int) $monthDays->sum('late_minutes'),
                'worked_seconds' => $monthDays->sum(fn (AttendanceDay $day) => $day->currentWorkedSeconds()) + $monthUnscheduled->sum('worked_seconds'),
            ],
            'weekPay' => $this->weekPay($user),
            'pendingLeave' => LeaveRequest::query()->where('user_id', $user->id)->where('status', 'pending')->count(),
        ];
    }

    /**
     * This week's pay estimate: scheduled pay for the week's published shifts, and what has been earned so far.
     *
     * @return array{rate: float, expected: float, earned: float, scheduled_hours: float, worked_seconds: int, shifts: int, from: CarbonInterface, to: CarbonInterface}
     */
    private function weekPay(User $user): array
    {
        $from = now()->startOfWeek();
        $to = now()->endOfWeek();
        $rate = (float) $user->hourly_rate;

        $shifts = Shift::query()->where('user_id', $user->id)->where('is_published', true)->whereBetween('starts_at', [$from, $to])->get();
        $weekDays = AttendanceDay::query()->with('activeBreak')->where('user_id', $user->id)->betweenDates('work_date', $from, $to)->get();
        $worked = $weekDays->toBase()->map(fn (AttendanceDay $day) => $day->currentWorkedSeconds())
            ->concat($this->approvedUnscheduled($user, $from, $to)->pluck('worked_seconds'));
        $scheduledHours = round($shifts->sum(fn (Shift $shift) => $shift->paidHours()), 2);

        return [
            'rate' => $rate,
            'expected' => round($scheduledHours * $rate, 2),
            'earned' => round($worked->sum(fn (int $seconds) => Money::forTime($seconds, $rate)), 2),
            'scheduled_hours' => $scheduledHours,
            'worked_seconds' => (int) $worked->sum(),
            'shifts' => $shifts->count(),
            'from' => $from,
            'to' => $to,
        ];
    }

    /**
     * @return Collection<int, UnscheduledShift>
     */
    private function approvedUnscheduled(User $user, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return UnscheduledShift::query()->where('user_id', $user->id)->where('status', 'approved')->betweenDates('started_at', $from, $to)->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function managerData(User $user): array
    {
        $team = User::query()->managedBy($user)->active()->with('department:id,name,color')->orderBy('name')->get();
        $teamIds = $team->pluck('id');
        $others = $teamIds->reject(fn (int $id) => $id === $user->id);

        $todayRecords = AttendanceDay::query()
            ->with('activeBreak')
            ->whereIn('user_id', $teamIds)
            ->where(fn ($query) => $query->whereDate('work_date', today())
                ->orWhere(fn ($open) => $open->whereNotNull('clock_in_at')->whereNull('clock_out_at')->whereDate('work_date', '>=', today()->subDays(AttendanceDay::EDITABLE_DAYS - 1))))
            ->get()
            ->sortBy(fn (AttendanceDay $day) => [$day->isOpen(), $day->work_date->timestamp])
            ->keyBy('user_id');
        $onLeave = LeaveRequest::query()->with('user:id,name,avatar_path', 'leaveType:id,name,color')->whereIn('user_id', $teamIds)->where('status', 'approved')->overlapping(today()->toDateString(), today()->toDateString())->get();
        $unscheduledShifts = UnscheduledShift::query()->with('user')->awaitingDecisionBy($user)->oldest('started_at')->get();
        $onUnscheduledShift = $unscheduledShifts->filter->isRunning()->keyBy('user_id');
        $onLeaveIds = $onLeave->pluck('user_id');

        $board = $team->map(fn (User $member) => [
            'user' => $member,
            'record' => $todayRecords->get($member->id),
            'unscheduled' => $onUnscheduledShift->get($member->id),
            'status' => match (true) {
                $onUnscheduledShift->has($member->id) => 'unscheduled',
                $onLeaveIds->contains($member->id) => 'leave',
                $todayRecords->get($member->id)?->isOnBreak() ?? false => 'break',
                $todayRecords->get($member->id)?->isOpen() ?? false => 'working',
                $todayRecords->get($member->id)?->status !== null => $todayRecords->get($member->id)->status,
                $todayRecords->get($member->id)?->clock_out_at !== null => 'done',
                default => 'absent',
            },
        ]);

        $trendStart = CarbonImmutable::today()->subDays(13);
        $trend = AttendanceDay::query()
            ->whereIn('user_id', $teamIds)
            ->betweenDates('work_date', $trendStart, today())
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
                'working' => $board->whereIn('status', ['working', 'unscheduled'])->count(),
                'break' => $board->where('status', 'break')->count(),
                'late' => $todayRecords->where('is_late', true)->count(),
                'leave' => $onLeave->count(),
                'absent' => $board->whereIn('status', ['absent', 'no_show', 'sick', 'excused'])->count(),
            ],
            'approvalCount' => $user->pendingApprovalCount(),
            'unscheduledShifts' => $unscheduledShifts,
            ...$this->leave->awaitingDecisionBy($user),
            'expenseCount' => Expense::query()->whereIn('user_id', $others)->where('status', 'pending')->count(),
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
