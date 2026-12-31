@php
    $allowance = \App\Models\Setting::breakAllowanceSeconds();
    $warning = (int) \App\Models\Setting::get('break_warning_minutes') * 60;
    $isOpen = $today?->isOpen() ?? false;
    $onBreak = $today?->isOnBreak() ?? false;
    $finished = $today && $today->clock_out_at;
@endphp
<div class="card @container overflow-hidden"
     x-data="workTimer({ worked: {{ $today?->currentWorkedSeconds() ?? 0 }}, breakUsed: {{ $today?->currentBreakSeconds() ?? 0 }}, allowance: {{ max(1, $allowance) }}, working: {{ $isOpen && ! $onBreak ? 'true' : 'false' }}, onBreak: {{ $onBreak ? 'true' : 'false' }} })">
    <div class="group relative bg-gradient-to-br from-brand-900 via-brand-800 to-aqua-500 px-5 py-4 text-white">
        <div class="pointer-events-none absolute inset-0 bg-brand-950 opacity-0 transition-opacity duration-200 group-hover:opacity-40"></div>
        <svg viewBox="0 0 100 100" class="pointer-events-none absolute top-1/2 right-3 hidden size-32 -translate-y-1/2 text-aqua-400/50 @sm:block" fill="none" stroke="currentColor" stroke-width="5" stroke-linecap="round" aria-hidden="true"><circle cx="50" cy="50" r="44" /><path d="M50 24v28h15" /></svg>
        <div class="relative">
            <h2 class="flex items-center gap-3 text-base font-semibold"><span class="inline-flex size-6 items-center justify-center rounded-full bg-aqua-400 text-brand-900"><x-icon name="clock" class="size-5" /></span> Time Clock</h2>
            <p class="mt-1.5 text-sm text-aqua-200">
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
            <p class="mt-1 flex items-center gap-2 text-sm text-brand-100">@if ($finished)<x-icon name="check" class="size-4 text-aqua-400" />@endif Worked today, breaks excluded</p>
        </div>
    </div>

    <div class="space-y-4 p-5">
        <div>
            <div class="mb-1.5 flex items-center justify-between text-xs">
                <span class="font-semibold text-brand-700">Break used</span>
                <span class="tabular-nums" :class="overrun > 0 ? 'font-semibold text-rust-600' : (breakUsed >= {{ $warning }} ? 'text-amber-600' : 'text-brand-500')">
                    <span x-text="format(breakUsed).slice(0, 5)"></span> of {{ intdiv($allowance, 60) }} min
                    <template x-if="overrun > 0"><span> · over by <span x-text="Math.ceil(overrun / 60)"></span> min</span></template>
                </span>
            </div>
            @if (! $finished)
            <div class="h-2 w-full overflow-hidden rounded-full bg-brand-100">
                <div class="h-full rounded-full transition-all" :class="overrun > 0 ? 'bg-rust-500' : (breakUsed >= {{ $warning }} ? 'bg-amber-400' : 'bg-aqua-400')" :style="`width: ${breakPercent}%`"></div>
            </div>
            @endif
        </div>

        @if (! $today?->clock_in_at)
            <form method="POST" action="{{ route('attendance.clock-in') }}" class="flex flex-col gap-3 sm:flex-row">
                @csrf
                <select name="work_mode" aria-label="Where are you working?" class="input sm:w-40">
                    <option value="office">In office</option>
                    <option value="remote">Remote</option>
                    <option value="field">Client site</option>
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
        @else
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
    </div>
</div>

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
