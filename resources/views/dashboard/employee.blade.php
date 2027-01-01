@php
    use App\Support\Duration;
    use App\Support\Money;

    $earnedPercent = $weekPay['expected'] > 0 ? min(100, (int) round($weekPay['earned'] / $weekPay['expected'] * 100)) : 0;
@endphp
<x-layouts.app title="Home">
    <x-page-header :title="'Good '.(now()->hour < 12 ? 'morning' : (now()->hour < 17 ? 'afternoon' : 'evening')).', '.$user->firstName()" subtitle="Here's your overview for today">
        <a href="{{ route('leave.create') }}" class="btn-primary px-5 py-2.5"><x-icon name="calendar" class="size-5" /> Request time off</a>
    </x-page-header>

    {{-- Wide screens: three columns with two cards each, every card only as tall as it needs. The order-* classes keep phones reading clock, my shifts, today's shifts, pay, then the rest. --}}
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <div class="contents xl:flex xl:flex-col xl:gap-4">
            @include('dashboard._clock-card')

            {{-- Your month: days worked, hours worked and punctuality --}}
            <div class="card card-body order-5 xl:flex-1">
                <x-card-heading icon="calendar" :title="'Your '.now()->format('F')" subtitle="So far this month" :href="route('attendance.index')" link="History" />
                <dl class="mt-4 grid grid-cols-3 divide-x divide-brand-100">
                    @foreach ([
                        ['calendar', $monthSummary['present'], Str::plural('day', $monthSummary['present']).' worked', false],
                        ['clock', Duration::hm($monthSummary['worked_seconds']), 'hours worked', false],
                        $monthSummary['late']
                            ? ['warning', $monthSummary['late'], 'late '.Str::plural('arrival', $monthSummary['late']).' · '.Duration::minutes($monthSummary['late_minutes']), true]
                            : ['check', 0, 'late arrivals. Well done!', false],
                    ] as [$icon, $value, $label, $isWarning])
                        <div class="flex flex-col items-center px-2 text-center">
                            <span @class(['icon-tile size-11', 'bg-rust-100 text-rust-600' => $isWarning])><x-icon :name="$icon" class="size-6" /></span>
                            <dd class="mt-2 text-xl font-bold whitespace-nowrap text-brand-900">{{ $value }}</dd>
                            <dt class="mt-0.5 text-xs text-brand-500">{{ $label }}</dt>
                        </div>
                    @endforeach
                </dl>
            </div>
        </div>

        <div class="contents xl:flex xl:flex-col xl:gap-4">
            {{-- My next shifts --}}
            <div class="card card-body order-1">
                <x-card-heading icon="calendar" title="My next shifts" :href="route('schedule.index')" link="View schedule" class="mb-2" />
                <div class="divide-y divide-brand-100">
                    @forelse ($nextShifts as $shift)
                        @php $isPending = $pendingShiftIds->contains($shift->id); @endphp
                        <div class="flex items-center gap-3 py-2.5">
                            <div class="icon-tile size-13 flex-col rounded-xl">
                                <span class="text-[11px] font-semibold uppercase">{{ $shift->starts_at->isToday() ? 'Today' : $shift->starts_at->format('D') }}</span>
                                <span class="text-xl leading-tight font-bold text-brand-900">{{ $shift->starts_at->format('j') }}</span>
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold tracking-tight whitespace-nowrap text-brand-900">{{ $shift->starts_at->format('g:i A') }} – {{ $shift->ends_at->format('g:i A') }}</p>
                                @if ($isPending)
                                    <p class="mt-0.5 text-xs font-medium text-amber-700">Change requested · waiting for approval</p>
                                @else
                                    <p class="mt-0.5 flex items-center gap-1.5 text-xs text-brand-500"><x-icon name="briefcase" class="size-4 shrink-0" /> <span class="truncate">{{ $shift->position ?? 'Shift' }}@if ($shift->location) · {{ $shift->location }}@endif</span></p>
                                @endif
                            </div>
                            @if (! $isPending && $shift->starts_at->isFuture())
                                <button type="button" class="btn-soft btn-sm" x-data x-on:click="$dispatch('request-shift-change', {{ Js::from($shift->requestPayload()) }})">Change</button>
                            @endif
                        </div>
                    @empty
                        <p class="py-3 text-sm text-brand-500">No upcoming shifts yet. Your manager will publish them here.</p>
                    @endforelse
                </div>
            </div>

            @include('dashboard._today-shifts-card', ['class' => 'order-2'])
        </div>

        <div class="contents xl:flex xl:flex-col xl:gap-4">
            {{-- This week's pay: what the published shifts pay, and what has been earned so far --}}
            <div class="card card-body order-3">
                <x-card-heading icon="card" title="This week's pay" :subtitle="$weekPay['from']->format('D, j M').' – '.$weekPay['to']->format('D, j M').' · estimate before tax'">
                    <span class="icon-tile size-8" title="Paid hours on your published shifts × your hourly rate, before tax."><x-icon name="info" class="size-5" /></span>
                </x-card-heading>

                @if ($weekPay['rate'] <= 0)
                    <p class="mt-4 rounded-lg bg-brand-50 px-3 py-2.5 text-sm text-brand-600">Your hourly rate hasn't been set yet. Ask HR to add it to your profile to see your pay here.</p>
                @else
                    <p class="mt-3 text-4xl font-bold tracking-tight text-brand-900">{{ Money::format($weekPay['expected']) }}</p>
                    <p class="text-sm text-brand-500">
                        @if ($weekPay['shifts'])
                            expected for {{ $weekPay['shifts'] }} {{ Str::plural('shift', $weekPay['shifts']) }} ({{ Number::format($weekPay['scheduled_hours'], maxPrecision: 2) }}h paid) at {{ Money::format($weekPay['rate']) }}/h
                        @else
                            no published shifts this week
                        @endif
                    </p>
                    <div class="mt-5 flex items-baseline justify-between text-sm font-semibold text-brand-900">
                        <span>Earned so far</span>
                        <span>{{ Money::format($weekPay['earned']) }}</span>
                    </div>
                    <x-progress :value="$earnedPercent" tone="green" class="mt-2 h-2.5!" role="progressbar" aria-valuenow="{{ $earnedPercent }}" aria-valuemin="0" aria-valuemax="100" aria-label="Earned so far" />
                    <p class="mt-2.5 flex items-center gap-2 text-xs text-brand-500"><x-icon name="clock" class="size-4 text-aqua-600" /> {{ Duration::hm($weekPay['worked_seconds']) }} worked this week</p>
                @endif
            </div>

            {{-- Time off balance and the next bank holidays --}}
            <div class="card card-body order-4 xl:flex-1">
                <x-card-heading icon="plane" title="Time off balance" :href="route('leave.index')" link="History" class="mb-3" />
                <div class="space-y-2.5">
                    @forelse ($balances as $balance)
                        <div>
                            <div class="flex items-center justify-between text-sm">
                                <span class="flex items-center gap-2.5 text-brand-800"><span class="size-3 rounded-full" style="background: {{ $balance->leaveType->color }}"></span>{{ $balance->leaveType->name }}</span>
                                <span class="text-brand-500"><strong class="text-brand-900">{{ Number::format($balance->remaining(), maxPrecision: 1) }}</strong> / {{ Number::format($balance->allocated, maxPrecision: 1) }} days</span>
                            </div>
                            <x-progress :value="$balance->allocated ? $balance->remaining() / $balance->allocated * 100 : 0" class="mt-1 h-1.5!" />
                        </div>
                    @empty
                        <p class="text-sm text-brand-500">No leave types configured yet.</p>
                    @endforelse
                </div>
                @if ($pendingLeave)
                    <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-700">{{ $pendingLeave }} {{ Str::plural('request', $pendingLeave) }} waiting for approval.</p>
                @endif
                @if ($holidays->isNotEmpty())
                    <div class="mt-4 border-t border-brand-100 pt-3">
                        <h3 class="mb-1 text-xs font-semibold text-brand-900 uppercase">Upcoming holidays</h3>
                        @foreach ($holidays as $holiday)
                            <div class="flex items-center gap-2.5 py-0.5 text-xs text-brand-600"><x-icon name="calendar" class="size-4 text-aqua-600" /><span class="flex-1">{{ $holiday->name }}</span><span>{{ $holiday->date->format('D, M j') }}</span></div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        {{-- My tasks --}}
        <div class="card card-body">
            <x-card-heading icon="tasks" title="My tasks" :href="route('tasks.index')" class="border-b border-brand-100 pb-4" />
            <div class="divide-y divide-brand-100">
                @forelse ($myTasks as $task)
                    <div class="flex items-center gap-3 py-3 last:pb-0">
                        <form method="POST" action="{{ route('tasks.status', $task) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="status" value="done">
                            <button class="flex size-6 items-center justify-center rounded-full border-2 border-brand-200 text-transparent transition hover:border-emerald-500 hover:text-emerald-500" aria-label="Mark {{ $task->title }} as done" title="Mark done"><x-icon name="check" class="size-3.5" /></button>
                        </form>
                        <a href="{{ route('tasks.show', $task) }}" class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-brand-900">{{ $task->title }}</p>
                            <p class="truncate text-xs text-brand-500">{{ $task->project?->name ?? 'General' }} @if ($task->due_date) · <span @class(['font-semibold text-rust-600' => $task->isOverdue()])>Due {{ $task->due_date->isToday() ? 'today' : $task->due_date->format('M j') }}</span>@endif</p>
                        </a>
                        <x-status :value="$task->priority" />
                        <x-status :value="$task->status" class="hidden sm:inline-flex" />
                    </div>
                @empty
                    <x-empty icon="tasks" title="No open tasks" class="py-6!">You're all clear. New assignments will show up here.</x-empty>
                @endforelse
            </div>
        </div>

        @include('dashboard._projects-card', ['projects' => $myProjects])
        @include('dashboard._announcements-card')
    </div>

    @include('partials.shift-request-modal')
</x-layouts.app>
