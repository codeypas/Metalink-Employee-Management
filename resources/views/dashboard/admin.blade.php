<x-layouts.app title="Dashboard">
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
        <x-stat label="On leave" :value="$live['leave']" icon="briefcase" tone="aqua" />
        <x-stat label="Not in" :value="$live['absent']" icon="x" />
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <div class="space-y-6 xl:col-span-2">
            {{-- Attendance trend --}}
            <div class="card card-body">
                <div class="mb-4 flex items-center justify-between">
                    <h3 class="card-title">Attendance, last 14 days</h3>
                    <a href="{{ route('analytics.index') }}" class="text-xs font-semibold text-aqua-600 hover:underline">Full analytics</a>
                </div>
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

            {{-- Live board --}}
            <div class="card">
                <div class="flex items-center justify-between border-b border-brand-100 px-5 py-4">
                    <h3 class="card-title">Who's in today</h3>
                    <a href="{{ route('timecards.index') }}" class="text-xs font-semibold text-aqua-600 hover:underline">Timecards</a>
                </div>
                <div class="table-wrap max-h-96 overflow-y-auto">
                    <table class="table">
                        <thead><tr><th>Employee</th><th>Status</th><th>Clock in</th><th>Worked</th><th>Break</th></tr></thead>
                        <tbody>
                            @foreach ($board as $row)
                                @php $record = $row['record']; @endphp
                                <tr>
                                    <td><a href="{{ route('people.show', $row['user']) }}" class="flex items-center gap-3"><x-avatar :user="$row['user']" size="sm" /><span><span class="block font-medium">{{ $row['user']->name }}</span><span class="text-xs text-brand-500">{{ $row['user']->department?->name }}</span></span></a></td>
                                    <td>
                                        @switch($row['status'])
                                            @case('working') <x-badge tone="green">Working</x-badge> @break
                                            @case('break') <x-badge tone="amber">On break</x-badge> @break
                                            @case('leave') <x-badge tone="aqua">On leave</x-badge> @break
                                            @case('done') <x-badge tone="gray">Clocked out</x-badge> @break
                                            @default <x-badge tone="red">Not in</x-badge>
                                        @endswitch
                                        @if ($record?->is_late) <x-badge tone="rust">Late {{ $record->late_minutes }}m</x-badge>@endif
                                    </td>
                                    <td class="tabular-nums">{{ $record?->clock_in_at?->format('g:i A') ?? '—' }}</td>
                                    <td class="tabular-nums">{{ $record ? \App\Support\Duration::hm($record->currentWorkedSeconds()) : '—' }}</td>
                                    <td class="tabular-nums @if ($record?->breakOverrunSeconds()) font-semibold text-rust-600 @endif">{{ $record ? \App\Support\Duration::hm($record->currentBreakSeconds()) : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Departments --}}
            <div class="card card-body">
                <h3 class="card-title mb-4">Departments</h3>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($departments as $department)
                        <a href="{{ route('departments.show', $department) }}" class="rounded-xl border border-brand-100 p-4 transition hover:-translate-y-0.5 hover:shadow-card" style="border-top: 4px solid {{ $department->color }}">
                            <p class="font-display font-semibold text-brand-900">{{ $department->name }}</p>
                            <div class="mt-3 grid grid-cols-2 gap-2 text-xs">
                                <div><p class="text-brand-500">Headcount</p><p class="text-base font-semibold text-brand-900">{{ $department->headcount }}</p></div>
                                <div><p class="text-brand-500">In today</p><p class="text-base font-semibold text-emerald-600">{{ $department->present_today }}</p></div>
                                <div><p class="text-brand-500">Open tasks</p><p class="text-base font-semibold text-brand-900">{{ $department->open_tasks }}</p></div>
                                <div><p class="text-brand-500">Overdue</p><p class="text-base font-semibold {{ $department->overdue_tasks ? 'text-rust-600' : 'text-brand-900' }}">{{ $department->overdue_tasks }}</p></div>
                            </div>
                        </a>
                    @endforeach
                </div>
            </div>

            @include('dashboard._projects', ['projects' => $projects, 'title' => 'Project tracker'])
        </div>

        <div class="space-y-6">
            @include('partials.clock-card')

            <div class="card card-body">
                <h3 class="card-title mb-3">Needs your attention</h3>
                <div class="space-y-2">
                    <a href="{{ route('approvals.index') }}" class="flex items-center justify-between rounded-xl bg-brand-50 px-4 py-3 hover:bg-brand-100"><span class="flex items-center gap-2 text-sm text-brand-800"><x-icon name="inbox" class="size-4" /> Leave, timecard and shift requests</span><span class="font-display font-semibold {{ $approvalCount ? 'text-rust-600' : 'text-brand-500' }}">{{ $approvalCount }}</span></a>
                    <a href="{{ route('expenses.index') }}" class="flex items-center justify-between rounded-xl bg-brand-50 px-4 py-3 hover:bg-brand-100"><span class="flex items-center gap-2 text-sm text-brand-800"><x-icon name="receipt" class="size-4" /> Expense claims</span><span class="font-display font-semibold {{ $expenseCount ? 'text-rust-600' : 'text-brand-500' }}">{{ $expenseCount }}</span></a>
                </div>
            </div>

            <div class="card card-body">
                <h3 class="card-title mb-3">Overdue tasks</h3>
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

            <div class="card card-body">
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="card-title">Off this week</h3>
                    <a href="{{ route('leave.calendar') }}" class="text-xs font-semibold text-aqua-600 hover:underline">Calendar</a>
                </div>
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

            @include('dashboard._announcements')
        </div>
    </div>
</x-layouts.app>
