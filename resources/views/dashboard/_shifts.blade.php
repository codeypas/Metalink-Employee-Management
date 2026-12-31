<div class="card card-body">
    <div class="mb-3 flex items-center justify-between">
        <h3 class="card-title">My next shifts</h3>
        <a href="{{ route('schedule.index') }}" class="text-xs font-semibold text-aqua-600 hover:underline">Schedule</a>
    </div>
    @forelse ($nextShifts as $shift)
        <div class="flex items-center gap-3 py-2">
            <div class="flex size-11 flex-col items-center justify-center rounded-xl bg-brand-50 text-brand-800">
                <span class="text-[10px] font-semibold uppercase">{{ $shift->starts_at->format('D') }}</span>
                <span class="font-display text-sm leading-none font-semibold">{{ $shift->starts_at->format('j') }}</span>
            </div>
            <div class="text-sm">
                <p class="font-medium text-brand-900">{{ $shift->starts_at->format('g:i A') }} to {{ $shift->ends_at->format('g:i A') }}</p>
                <p class="text-xs text-brand-500">{{ $shift->position ?? 'Shift' }} @if ($shift->location) · {{ $shift->location }}@endif</p>
            </div>
        </div>
    @empty
        <p class="text-sm text-brand-500">No upcoming shifts published.</p>
    @endforelse
</div>
