<x-layouts.app title="Time clock">
    <x-page-header title="Time clock" subtitle="Clock in, take your 1-hour break and see your timesheet.">
        <button class="btn-secondary" x-data x-on:click="$dispatch('open-modal', 'correction')"><x-icon name="pencil" class="size-4" /> Request correction</button>
    </x-page-header>

    <div class="grid gap-6 xl:grid-cols-3">
        <div class="space-y-6">
            @include('dashboard._clock-card')

            @if ($today && $today->breaks->isNotEmpty())
                <div class="card card-body">
                    <h3 class="card-title mb-3">Today's breaks</h3>
                    @foreach ($today->breaks as $break)
                        <div class="flex items-center justify-between py-1.5 text-sm">
                            <span class="text-brand-700">{{ $break->started_at->format('g:i A') }} to {{ $break->ended_at?->format('g:i A') ?? 'now' }}</span>
                            <span class="font-semibold tabular-nums text-brand-900">{{ \App\Support\Duration::hm($break->durationSeconds()) }}</span>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($unscheduledShifts->isNotEmpty())
                <div class="card card-body">
                    <h3 class="card-title mb-2">Unscheduled shifts · {{ $month->format('F') }}</h3>
                    @foreach ($unscheduledShifts as $shift)
                        <div class="flex items-center justify-between py-2 text-sm">
                            <div><p class="font-medium text-brand-800">{{ $shift->started_at->format('D, M j') }}</p><p class="text-xs text-brand-500">{{ $shift->started_at->format('g:i A') }} to {{ $shift->ended_at?->format('g:i A') ?? 'now' }}@if ($shift->ended_at) · {{ \App\Support\Duration::hm($shift->worked_seconds) }}@endif</p></div>
                            <x-status :value="$shift->status" />
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="card card-body">
                <h3 class="card-title mb-3">Correction requests</h3>
                @forelse ($corrections as $correction)
                    <div class="flex items-center justify-between py-2 text-sm">
                        <div><p class="font-medium text-brand-800">{{ $correction->work_date->format('D, M j') }}</p><p class="text-xs text-brand-500">{{ $correction->requested_clock_in ? substr($correction->requested_clock_in, 0, 5) : '—' }} to {{ $correction->requested_clock_out ? substr($correction->requested_clock_out, 0, 5) : '—' }}</p></div>
                        <x-status :value="$correction->status" />
                    </div>
                @empty
                    <p class="text-sm text-brand-500">Forgot to clock in or out? Send a correction and your manager will fix it.</p>
                @endforelse
            </div>
        </div>

        <div class="space-y-6 xl:col-span-2">
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
                <x-stat label="Days present" :value="$summary['present']" icon="calendar" />
                <x-stat label="Hours worked" :value="\App\Support\Duration::hm($summary['worked'])" icon="clock" tone="aqua" />
                <x-stat label="Late arrivals" :value="$summary['late']" icon="warning" :tone="$summary['late'] ? 'rust' : 'green'" />
                <x-stat label="Break overruns" :value="$summary['overruns']" icon="pause" :tone="$summary['overruns'] ? 'amber' : 'green'" />
            </div>

            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Timesheet · {{ $month->format('F Y') }}</h3>
                    <div class="flex items-center gap-2">
                        <a href="{{ route('attendance.index', ['month' => $month->subMonth()->format('Y-m')]) }}" class="btn-ghost btn-sm" aria-label="Previous"><x-icon name="chevron-left" class="size-4" /></a>
                        <a href="{{ route('attendance.index') }}" class="btn-ghost btn-sm">This month</a>
                        <a href="{{ route('attendance.index', ['month' => $month->addMonth()->format('Y-m')]) }}" class="btn-ghost btn-sm" aria-label="Next"><x-icon name="chevron-right" class="size-4" /></a>
                    </div>
                </div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Date</th><th>In</th><th>Out</th><th>Break</th><th>Worked</th><th>Mode</th><th>Status</th></tr></thead>
                        <tbody>
                            @forelse ($days as $day)
                                <tr>
                                    <td class="font-medium">{{ $day->work_date->format('D, M j') }}</td>
                                    <td class="tabular-nums">{{ $day->clock_in_at?->format('g:i A') ?? '—' }} @if ($day->is_late)<x-badge tone="rust">{{ $day->lateLabel() }}</x-badge>@endif @if ($day->status)<x-badge tone="amber">{{ $day->markedStatusLabel() }}</x-badge>@endif</td>
                                    <td class="tabular-nums">{{ $day->clock_out_at?->format('g:i A') ?? '—' }} @if ($day->auto_closed)<x-badge tone="amber">Auto</x-badge>@endif</td>
                                    <td class="tabular-nums @if ($day->break_seconds > $allowance) font-semibold text-rust-600 @endif">{{ \App\Support\Duration::hm($day->break_seconds) }}</td>
                                    <td class="font-semibold tabular-nums">{{ \App\Support\Duration::hm($day->clock_out_at ? $day->worked_seconds : $day->currentWorkedSeconds()) }}</td>
                                    <td class="capitalize">{{ $day->work_mode }}</td>
                                    <td><x-status :value="$day->approval_status" /></td>
                                </tr>
                            @empty
                                <tr><td colspan="7"><x-empty icon="clock" title="No records this month" /></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <x-modal name="correction" title="Request a timecard correction">
        <form method="POST" action="{{ route('attendance.corrections.store') }}" class="space-y-4">
            @csrf
            <x-input label="Date" name="work_date" type="date" :min="today()->subDays(\App\Models\AttendanceDay::EDITABLE_DAYS - 1)->toDateString()" :max="today()->toDateString()" hint="Only the last 7 days can be corrected." required />
            <div class="grid grid-cols-2 gap-3">
                <x-input label="Clock in" name="requested_clock_in" type="time" />
                <x-input label="Clock out" name="requested_clock_out" type="time" />
            </div>
            <x-input label="Total break (minutes)" name="requested_break_minutes" type="number" min="0" max="600" placeholder="60" />
            <x-textarea label="Reason" name="reason" rows="2" required placeholder="For example: forgot to clock out after a client call" />
            <div class="flex justify-end"><button class="btn-primary">Send request</button></div>
        </form>
    </x-modal>
</x-layouts.app>
