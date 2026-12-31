<x-layouts.app title="Team calendar">
    <x-page-header title="Team calendar" :subtitle="$month->format('F Y').' · approved and pending time off, plus company holidays'">
        <a href="{{ route('leave.calendar', ['month' => $month->subMonth()->format('Y-m')]) }}" class="btn-ghost" aria-label="Previous"><x-icon name="chevron-left" class="size-4" /></a>
        <a href="{{ route('leave.calendar') }}" class="btn-secondary">Today</a>
        <a href="{{ route('leave.calendar', ['month' => $month->addMonth()->format('Y-m')]) }}" class="btn-ghost" aria-label="Next"><x-icon name="chevron-right" class="size-4" /></a>
    </x-page-header>

    <div class="card overflow-hidden">
        <div class="grid grid-cols-7 border-b border-brand-100 bg-brand-50/70 text-center text-xs font-semibold tracking-wide text-brand-500 uppercase">
            @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $label)<div class="py-3">{{ $label }}</div>@endforeach
        </div>
        @foreach ($weeks as $week)
            <div class="grid grid-cols-7">
                @foreach ($week as $cell)
                    <div @class(['min-h-28 border-b border-l border-brand-50 p-2 first:border-l-0', 'bg-brand-50/40' => ! $cell['date']->isSameMonth($month), 'bg-aqua-50/60' => $cell['date']->isToday()])>
                        <p @class(['text-xs font-semibold', 'text-brand-300' => ! $cell['date']->isSameMonth($month), 'text-brand-700' => $cell['date']->isSameMonth($month), 'text-aqua-600' => $cell['date']->isToday()])>{{ $cell['date']->format('j') }}</p>
                        @if ($cell['holiday'])
                            <p class="mt-1 truncate rounded bg-rust-100 px-1.5 py-0.5 text-[11px] font-semibold text-rust-700" title="{{ $cell['holiday']->name }}">{{ $cell['holiday']->name }}</p>
                        @endif
                        @foreach ($cell['leave']->take(3) as $leave)
                            <p class="mt-1 truncate rounded px-1.5 py-0.5 text-[11px] font-medium text-white {{ $leave->status === 'pending' ? 'opacity-60' : '' }}" style="background: {{ $leave->leaveType->color }}" title="{{ $leave->user->name }} · {{ $leave->leaveType->name }} ({{ $leave->status }})">{{ $leave->user->firstName() }}</p>
                        @endforeach
                        @if ($cell['leave']->count() > 3)
                            <p class="mt-1 text-[11px] text-brand-500">+{{ $cell['leave']->count() - 3 }} more</p>
                        @endif
                    </div>
                @endforeach
            </div>
        @endforeach
    </div>
    <p class="mt-3 text-xs text-brand-500">Faded entries are pending approval.</p>
</x-layouts.app>
