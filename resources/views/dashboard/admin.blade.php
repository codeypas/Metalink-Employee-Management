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
            <div class="card" x-data="{ att: {} }">
                <div class="card-header">
                    <h3 class="card-title">Who's in today</h3>
                    <a href="{{ route('timecards.index') }}" class="text-xs font-semibold text-aqua-600 hover:underline">Timecards</a>
                </div>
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
                                    <td class="tabular-nums">{{ $record?->clock_in_at?->format('g:i A') ?? '—' }}</td>
                                    <td class="tabular-nums">{{ $record ? \App\Support\Duration::hm($record->currentWorkedSeconds()) : '—' }}</td>
                                    <td class="tabular-nums @if ($record?->breakOverrunSeconds()) font-semibold text-rust-600 @endif">{{ $record ? \App\Support\Duration::hm($record->currentBreakSeconds()) : '—' }}</td>
                                    <td class="text-right">
                                        @if ($row['status'] !== 'leave' && auth()->user()->canManage($row['user']))
                                            <button type="button" class="btn-ghost btn-sm" x-on:click="att = {{ Js::from([
                                                'name' => $row['user']->name,
                                                'state' => $row['status'],
                                                'clockedIn' => (bool) $record?->clock_in_at,
                                                'hasStatus' => (bool) $record?->status,
                                                'urls' => [
                                                    'clockIn' => route('team-attendance.clock-in', $row['user']),
                                                    'clockOut' => route('team-attendance.clock-out', $row['user']),
                                                    'breakStart' => route('team-attendance.break.start', $row['user']),
                                                    'breakEnd' => route('team-attendance.break.end', $row['user']),
                                                    'status' => route('team-attendance.status', $row['user']),
                                                ],
                                            ]) }}; $dispatch('open-modal', 'attendance')">Manage</button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <x-modal name="attendance" title="Manage today's attendance">
                    @php $now = now()->format('H:i'); @endphp
                    <p class="mb-4 text-sm text-brand-600"><span class="font-semibold text-brand-900" x-text="att.name"></span> · today only. Earlier days are locked; the employee is notified of every change.</p>

                    <template x-if="! att.clockedIn">
                        <form method="POST" :action="att.urls?.clockIn" class="mb-5 grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                            @csrf
                            <div><label class="label" for="att-in-time">Shift started at</label><input id="att-in-time" type="time" name="time" value="{{ $now }}" max="{{ $now }}" class="input" required></div>
                            <div><label class="label" for="att-mode">Where</label><select id="att-mode" name="work_mode" class="input"><option value="office">In office</option><option value="remote">Remote</option></select></div>
                            <button class="btn-primary"><x-icon name="play" class="size-4" /> Start shift</button>
                        </form>
                    </template>

                    <template x-if="att.state === 'working' || att.state === 'break'">
                        <div class="mb-5 space-y-3">
                            <form method="POST" :action="att.state === 'break' ? att.urls?.breakEnd : att.urls?.breakStart">
                                @csrf
                                <button class="btn-secondary w-full"><x-icon name="pause" class="size-4" /> <span x-text="att.state === 'break' ? 'End break now' : 'Start break now'"></span></button>
                            </form>
                            <form method="POST" :action="att.urls?.clockOut" class="grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end">
                                @csrf
                                <div><label class="label" for="att-out-time">Shift ended at</label><input id="att-out-time" type="time" name="time" value="{{ $now }}" max="{{ $now }}" class="input" required></div>
                                <button class="btn-primary"><x-icon name="x" class="size-4" /> End shift</button>
                            </form>
                        </div>
                    </template>

                    <template x-if="att.state !== 'working' && att.state !== 'break'">
                        <div>
                            <p class="label">Or set a status for today</p>
                            <div class="flex flex-wrap gap-2">
                                @foreach (\App\Models\AttendanceDay::STATUSES as $value => $label)
                                    <form method="POST" :action="att.urls?.status" @if ($value === 'no_show') x-show="! att.clockedIn" @endif>
                                        @csrf
                                        <button name="status" value="{{ $value }}" class="btn-secondary btn-sm">{{ $label }}</button>
                                    </form>
                                @endforeach
                                <form method="POST" :action="att.urls?.status" x-show="att.hasStatus">
                                    @csrf
                                    <button class="btn-ghost btn-sm">Clear status</button>
                                </form>
                            </div>
                        </div>
                    </template>
                </x-modal>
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
