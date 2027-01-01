<x-layouts.app title="Home">
    <x-page-header :title="'Good '.(now()->hour < 12 ? 'morning' : (now()->hour < 17 ? 'afternoon' : 'evening')).', '.$user->firstName()" :subtitle="($user->isAdmin() ? 'Company overview' : $user->department?->name.' overview').' for '.now()->format('l, F j')">
        <a href="{{ route('approvals.index') }}" class="btn-secondary"><x-icon name="inbox" class="size-4" /> Approvals @if ($approvalCount)<span class="rounded-full bg-rust-500 px-2 text-xs text-white">{{ $approvalCount }}</span>@endif</a>
        <a href="{{ route('tasks.index', ['view' => 'team']) }}" class="btn-primary"><x-icon name="plus" class="size-4" /> Assign task</a>
    </x-page-header>

    {{-- Live attendance --}}
    <div class="grid grid-cols-2 gap-4 md:grid-cols-3 xl:grid-cols-6">
        <x-stat label="Team" :value="$live['team']" icon="users" />
        <x-stat label="Working" :value="$live['working']" icon="play" tone="green" />
        <x-stat label="On break" :value="$live['break']" icon="pause" tone="amber" />
        <x-stat label="Late today" :value="$live['late']" icon="warning" tone="rust" />
        <x-stat label="On leave" :value="$live['leave']" icon="plane" tone="aqua" />
        <x-stat label="Not in" :value="$live['absent']" icon="x" />
    </div>

    {{-- Requests to approve or reject --}}
    <div class="mt-4 space-y-4">
        @if ($leaveRequests->isNotEmpty())
            @include('partials.leave-requests-card')
        @endif
        @if ($unscheduledShifts->isNotEmpty())
            @include('partials.unscheduled-shifts-card')
        @endif
        @if ($leaveRequests->isEmpty() && $unscheduledShifts->isEmpty())
            <p class="card flex items-center gap-3 px-5 py-3.5 text-sm text-brand-600"><x-icon name="check" class="size-5 text-emerald-600" /> No time off or unscheduled shift requests waiting. New ones will show here to approve.</p>
        @endif
    </div>

    {{-- Three columns with two cards each --}}
    <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <div class="flex flex-col gap-4">
            @include('dashboard._clock-card')

            <div class="card card-body xl:flex-1">
                <x-card-heading icon="inbox" title="Needs your attention" class="mb-3" />
                <div class="space-y-2">
                    <a href="{{ route('approvals.index') }}" class="flex items-center justify-between rounded-xl bg-brand-50 px-4 py-3 hover:bg-brand-100"><span class="flex items-center gap-2 text-sm text-brand-800"><x-icon name="inbox" class="size-4" /> Leave, timecard and shift requests</span><span class="font-display font-semibold {{ $approvalCount ? 'text-rust-600' : 'text-brand-500' }}">{{ $approvalCount }}</span></a>
                    <a href="{{ route('expenses.index') }}" class="flex items-center justify-between rounded-xl bg-brand-50 px-4 py-3 hover:bg-brand-100"><span class="flex items-center gap-2 text-sm text-brand-800"><x-icon name="receipt" class="size-4" /> Expense claims</span><span class="font-display font-semibold {{ $expenseCount ? 'text-rust-600' : 'text-brand-500' }}">{{ $expenseCount }}</span></a>
                </div>
            </div>
        </div>

        <div class="flex flex-col gap-4">
            @include('dashboard._today-shifts-card')

            <div class="card card-body">
                <x-card-heading icon="warning" title="Overdue tasks" class="mb-3" />
                @forelse ($overdueTasks as $task)
                    <a href="{{ route('tasks.show', $task) }}" class="flex items-center gap-3 py-2">
                        <x-avatar :user="$task->assignee" size="xs" />
                        <span class="min-w-0 flex-1 truncate text-sm text-brand-800">{{ $task->title }}</span>
                        <span class="text-xs font-semibold text-rust-600">{{ $task->due_date->diffForHumans(short: true) }}</span>
                    </a>
                @empty
                    <p class="text-sm text-brand-500">Nothing overdue. Nice work.</p>
                @endforelse
            </div>
        </div>

        <div class="flex flex-col gap-4 md:max-xl:col-span-2">
            <div class="card card-body">
                <x-card-heading icon="plane" title="Off this week" :href="route('leave.calendar')" link="Calendar" class="mb-3" />
                @forelse ($weekOff as $leave)
                    <div class="flex items-center gap-3 py-2">
                        <x-avatar :user="$leave->user" size="sm" />
                        <div class="min-w-0 flex-1 text-sm">
                            <p class="truncate font-medium text-brand-900">{{ $leave->user->name }}</p>
                            <p class="text-xs text-brand-500">{{ $leave->start_date->format('M j') }}@if (! $leave->start_date->eq($leave->end_date)) to {{ $leave->end_date->format('M j') }}@endif</p>
                        </div>
                        <span class="badge text-white" style="background: {{ $leave->leaveType->color }}">{{ $leave->leaveType->name }}</span>
                    </div>
                @empty
                    <p class="text-sm text-brand-500">Everyone is in this week.</p>
                @endforelse
            </div>

            <div class="grid xl:flex-1">@include('dashboard._announcements-card')</div>
        </div>
    </div>

    <div class="mt-4">
        {{-- Live board --}}
        <div class="card">
            <x-card-heading icon="users" title="Who's in today" :href="route('timecards.index')" link="Timecards" class="p-5" />
            <div class="table-wrap max-h-96 overflow-y-auto">
                <table class="table">
                    <thead><tr><th>Employee</th><th>Status</th><th>Clock in</th><th>Worked</th><th>Break</th><th><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($board as $row)
                            @php $record = $row['record']; @endphp
                            <tr>
                                <td><a href="{{ route('people.show', $row['user']) }}" class="flex items-center gap-3"><x-avatar :user="$row['user']" size="sm" /><span><span class="block font-medium">{{ $row['user']->name }}</span><span class="text-xs text-brand-500">{{ $row['user']->department?->name }}</span></span></a></td>
                                <td>
                                    @switch($row['status'])
                                        @case('working') <x-badge tone="green">Working</x-badge> @break
                                        @case('unscheduled') <x-badge tone="green">Unscheduled shift</x-badge> @break
                                        @case('break') <x-badge tone="amber">On break</x-badge> @break
                                        @case('leave') <x-badge tone="aqua">On leave</x-badge> @break
                                        @case('done') <x-badge tone="gray">Clocked out</x-badge> @break
                                        @case('no_show') <x-badge tone="red">No-show</x-badge> @break
                                        @case('sick') <x-badge tone="amber">Sick</x-badge> @break
                                        @case('excused') <x-badge tone="aqua">Excused absence</x-badge> @break
                                        @default <x-badge tone="red">Not in</x-badge>
                                    @endswitch
                                    @if ($record?->is_late) <x-badge tone="rust">{{ $record->lateLabel() }}</x-badge>@endif
                                </td>
                                <td class="tabular-nums">{{ $row['unscheduled']?->started_at->format('g:i A') ?? $record?->clock_in_at?->format($record->work_date->isToday() ? 'g:i A' : 'D g:i A') ?? '—' }}</td>
                                <td class="tabular-nums">{{ $record ? \App\Support\Duration::hm($record->currentWorkedSeconds()) : '—' }}</td>
                                <td class="tabular-nums @if ($record?->breakOverrunSeconds()) font-semibold text-rust-600 @endif">{{ $record ? \App\Support\Duration::hm($record->currentBreakSeconds()) : '—' }}</td>
                                <td class="text-right">
                                    @if ($row['status'] !== 'leave' && auth()->user()->canManage($row['user']))
                                        <x-attendance-manage :person="$row['user']" :record="$record" />
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @include('partials.attendance-modal')
        </div>
    </div>

    <div class="mt-4 grid gap-4 xl:grid-cols-2">
        {{-- Attendance trend --}}
        <div class="card card-body">
            <x-card-heading icon="chart" title="Attendance, last 14 days" :href="route('analytics.index')" link="Full analytics" class="mb-4" />
            <div class="h-64" x-data="chart({{ Js::from([
                'type' => 'bar',
                'data' => [
                    'labels' => $trend['labels'],
                    'datasets' => [
                        ['label' => 'Present', 'data' => $trend['present'], 'backgroundColor' => '#16C7D9', 'borderRadius' => 6],
                        ['label' => 'Late', 'data' => $trend['late'], 'backgroundColor' => '#C2412C', 'borderRadius' => 6],
                    ],
                ],
                'options' => ['maintainAspectRatio' => false, 'plugins' => ['legend' => ['position' => 'bottom']], 'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]], 'x' => ['grid' => ['display' => false]]]],
            ]) }})"><canvas x-ref="canvas"></canvas></div>
        </div>

        @include('dashboard._projects-card', ['projects' => $projects, 'title' => 'Project tracker'])
    </div>
</x-layouts.app>
