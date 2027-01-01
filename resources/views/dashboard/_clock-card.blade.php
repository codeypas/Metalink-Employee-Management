@php
    $allowance = \App\Models\Setting::breakAllowanceSeconds();
    $warning = (int) \App\Models\Setting::get('break_warning_minutes') * 60;
    $isOpen = $today?->isOpen() ?? false;
    $onBreak = $today?->isOnBreak() ?? false;
    $finished = $today && $today->clock_out_at;
    $extraShift = $clockShifts->first->isRunning();
    $canClockIn = $clock['can_clock_in'] && ! $extraShift;
    $canStartExtraShift = ! $isOpen && ! $canClockIn && ! $extraShift && auth()->user()->role !== \App\Enums\Role::SuperAdmin;
@endphp
<div class="card @container overflow-hidden"
     x-data="workTimer({ worked: {{ $today?->currentWorkedSeconds() ?? 0 }}, breakUsed: {{ $today?->currentBreakSeconds() ?? 0 }}, allowance: {{ max(1, $allowance) }}, working: {{ $isOpen && ! $onBreak ? 'true' : 'false' }}, onBreak: {{ $onBreak ? 'true' : 'false' }} })">
    <div class="group relative bg-gradient-to-br from-aqua-50 via-aqua-100 to-aqua-200 px-5 py-4 text-brand-900">
        <div class="pointer-events-none absolute inset-0 bg-aqua-500 opacity-0 transition-opacity duration-200 group-hover:opacity-20"></div>
        <svg viewBox="0 0 100 100" class="pointer-events-none absolute top-1/2 right-3 hidden size-32 -translate-y-1/2 text-aqua-500/25 @sm:block" fill="none" stroke="currentColor" stroke-width="5" stroke-linecap="round" aria-hidden="true"><circle cx="50" cy="50" r="44" /><path d="M50 24v28h15" /></svg>
        <div class="relative">
            <h2 class="flex items-center gap-3 text-base font-semibold"><span class="inline-flex size-6 items-center justify-center rounded-full bg-aqua-600 text-white"><x-icon name="clock" class="size-4" /></span> Time Clock</h2>
            <p class="mt-1.5 text-sm font-medium text-brand-600">
                @if ($onBreak) On break since {{ $today->activeBreak->started_at->format('g:i A') }}
                @elseif ($isOpen) Clocked in at {{ $today->clock_in_at->format('g:i A') }}@if ($today->is_late) <span class="badge ml-1 bg-rust-500 text-white">{{ $today->lateLabel() }}</span>@endif
                @elseif ($finished) Day complete · {{ $today->clock_in_at->format('g:i A') }} to {{ $today->clock_out_at->format('g:i A') }}
                @else Not clocked in yet today
                @endif
            </p>
            @if ($isOpen && $today->work_date->isBefore(today()))
                <span class="badge mt-1 bg-amber-400 text-amber-950">Open from {{ $today->work_date->format('M j') }}</span>
            @endif
            <p class="mt-1 text-[2.75rem] leading-tight font-bold tracking-tight tabular-nums" x-text="format(worked)">{{ \App\Support\Duration::clock($today?->currentWorkedSeconds() ?? 0) }}</p>
            <p class="mt-1 flex items-center gap-2 text-sm text-brand-600">@if ($finished)<x-icon name="check" class="size-4 text-aqua-600" />@endif Worked today, breaks excluded</p>
        </div>
    </div>

    <div class="space-y-4 p-5">
        @if ($isOpen || $canClockIn)
        <div>
            <div class="mb-1.5 flex items-center justify-between text-xs">
                <span class="font-semibold text-brand-700">Break used</span>
                <span class="tabular-nums" :class="overrun > 0 ? 'font-semibold text-rust-600' : (breakUsed >= {{ $warning }} ? 'text-amber-600' : 'text-brand-500')">
                    <span x-text="format(breakUsed).slice(0, 5)"></span> of {{ intdiv($allowance, 60) }} min
                    <template x-if="overrun > 0"><span> · over by <span x-text="Math.ceil(overrun / 60)"></span> min</span></template>
                </span>
            </div>
            <div class="h-2 w-full overflow-hidden rounded-full bg-brand-100">
                <div class="h-full rounded-full transition-all" :class="overrun > 0 ? 'bg-rust-500' : (breakUsed >= {{ $warning }} ? 'bg-amber-400' : 'bg-aqua-400')" :style="`width: ${breakPercent}%`"></div>
            </div>
        </div>
        @endif

        @if ($canClockIn)
            @if ($clock['shift'])
                <p class="text-sm text-brand-600">Your shift: <strong class="text-brand-900">{{ $clock['shift']->starts_at->format('g:i A') }} – {{ $clock['shift']->ends_at->format('g:i A') }}</strong>@if ($clock['shift']->starts_at->isFuture()). You can start early; your pay counts from when you clock in.@endif</p>
            @endif
            <form method="POST" action="{{ route('attendance.clock-in') }}" class="flex flex-col gap-3 sm:flex-row">
                @csrf
                <select name="work_mode" aria-label="Where are you working?" class="input sm:w-40">
                    @foreach (\App\Models\AttendanceDay::WORK_MODES as $mode => $modeLabel)<option value="{{ $mode }}">{{ $modeLabel }}</option>@endforeach
                </select>
                <button class="btn-primary flex-1 py-3 text-base"><x-icon name="play" /> Clock in</button>
            </form>
        @elseif ($onBreak)
            <form method="POST" action="{{ route('attendance.break.end') }}">
                @csrf
                <button class="btn-teal w-full py-3 text-base"><x-icon name="play" /> End break</button>
            </form>
        @elseif ($isOpen)
            <div class="grid grid-cols-2 gap-3">
                <form method="POST" action="{{ route('attendance.break.start') }}">
                    @csrf
                    <button class="btn-secondary w-full py-3"><x-icon name="pause" /> Start break</button>
                </form>
                <button type="button" class="btn-primary w-full py-3" x-on:click="$dispatch('open-modal', 'clock-out')"><x-icon name="stop" /> Clock out</button>
            </div>
        @elseif ($finished)
            <div class="grid grid-cols-3 gap-3">
                @foreach ([
                    ['briefcase', 'Worked', \App\Support\Duration::hm($today->worked_seconds)],
                    ['coffee', 'Break', \App\Support\Duration::hm($today->break_seconds)],
                    ['building', 'Mode', ucfirst($today->work_mode)],
                ] as [$icon, $label, $value])
                    <div class="flex items-center gap-2.5 rounded-xl bg-brand-50 p-3">
                        <x-icon :name="$icon" class="hidden size-6 shrink-0 text-aqua-600 @sm:block" />
                        <div class="min-w-0"><p class="text-xs text-brand-500">{{ $label }}</p><p class="truncate text-sm font-semibold text-brand-900">{{ $value }}</p></div>
                    </div>
                @endforeach
            </div>
        @endif

        {{-- Not time to clock in yet: say when it opens, and refresh the page then --}}
        @if ($clock['opens_at'] && ! $extraShift)
            <p class="flex items-center gap-2 rounded-xl bg-brand-50 p-3 text-sm text-brand-700" x-init="setTimeout(() => document.activeElement.matches('input, textarea, select') || location.reload(), {{ (int) now()->diffInMilliseconds($clock['opens_at']) + 1000 }})"><x-icon name="info" class="size-5 shrink-0 text-aqua-600" /> <span>Your shift starts at {{ $clock['shift']->starts_at->format('g:i A') }}. Clock in opens at <strong>{{ $clock['opens_at']->format('g:i A') }}</strong>.</span></p>
        @elseif (! $isOpen && ! $finished && ! $canClockIn && ! $extraShift)
            <p class="text-sm text-brand-600">You have no shift to clock in for right now.</p>
        @endif

        {{-- Unscheduled shifts: today's, the one running now, and the button to start one --}}
        @if ($clockShifts->isNotEmpty() || $canStartExtraShift)
            <div class="space-y-2">
                @foreach ($clockShifts as $shift)
                    @if ($shift->isRunning())
                        <div class="flex items-center justify-between gap-3 rounded-xl bg-aqua-100 p-3" x-data="workTimer({ worked: {{ (int) $shift->started_at->diffInSeconds(now()) }}, breakUsed: 0, allowance: 1, working: true, onBreak: false })">
                            <div>
                                <p class="text-xs text-brand-600">Unscheduled shift · since {{ $shift->started_at->format($shift->started_at->isToday() ? 'g:i A' : 'D g:i A') }}</p>
                                <p class="text-xl font-bold text-brand-900 tabular-nums" x-text="format(worked)"></p>
                            </div>
                            <button type="button" class="btn-primary btn-sm" x-on:click="$dispatch('open-modal', 'end-unscheduled-shift')"><x-icon name="stop" class="size-4" /> End shift</button>
                        </div>
                    @else
                        <div class="flex items-center justify-between gap-3 text-xs">
                            <span class="text-brand-600">Unscheduled · {{ $shift->started_at->format('g:i A') }} to {{ $shift->ended_at->format('g:i A') }}</span>
                            <x-status :value="$shift->status" />
                        </div>
                    @endif
                @endforeach
                @if ($canStartExtraShift)
                    <button type="button" @class(['w-full', 'btn-soft btn-sm' => $finished, 'btn-primary py-3 text-base' => ! $finished]) x-on:click="$dispatch('open-modal', 'start-unscheduled-shift')"><x-icon name="plus" class="size-4" /> Start unscheduled shift</button>
                @endif
            </div>
        @endif
    </div>
</div>

@if ($canStartExtraShift)
    <x-modal name="start-unscheduled-shift" title="Start unscheduled shift">
        <form method="POST" action="{{ route('unscheduled-shifts.start') }}" class="space-y-4">
            @csrf
            <p class="text-sm text-brand-600">For extra work that isn't on your schedule. Time starts now, and your manager must approve the shift before it is paid.</p>
            <x-textarea label="Why are you working?" name="shift_reason" rows="2" maxlength="500" required placeholder="For example: covering for a colleague who is off sick" />
            <x-select label="Where are you working?" name="work_mode" id="unscheduled-work-mode" :options="\App\Models\AttendanceDay::WORK_MODES" selected="office" />
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-ghost" x-on:click="open = false">Cancel</button>
                <button class="btn-primary"><x-icon name="play" class="size-4" /> Start shift</button>
            </div>
        </form>
    </x-modal>
@elseif ($extraShift)
    <x-modal name="end-unscheduled-shift" title="End unscheduled shift">
        <form method="POST" action="{{ route('unscheduled-shifts.finish') }}" class="space-y-4">
            @csrf
            <p class="text-sm text-brand-600">The shift ends now and goes to your manager for approval.</p>
            <x-input label="Break taken (minutes)" name="break_minutes" id="unscheduled-break" type="number" min="0" max="600" value="0" required />
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-ghost" x-on:click="open = false">Cancel</button>
                <button class="btn-primary"><x-icon name="stop" class="size-4" /> End shift</button>
            </div>
        </form>
    </x-modal>
@endif

@if ($isOpen)
    <x-modal name="clock-out" title="Clock out">
        <form method="POST" action="{{ route('attendance.clock-out') }}" class="space-y-4">
            @csrf
            <p class="text-sm text-brand-600">You'll be clocked out now. Any running break ends at the same time.</p>
            <x-textarea label="Note for your manager (optional)" name="note" rows="2" placeholder="Anything to flag about today?" />
            <div class="flex justify-end gap-2">
                <button type="button" class="btn-ghost" x-on:click="open = false">Cancel</button>
                <button class="btn-primary"><x-icon name="stop" class="size-4" /> Clock out</button>
            </div>
        </form>
    </x-modal>
@endif
