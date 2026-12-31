<div class="card card-body flex flex-col">
    <div class="flex items-center justify-between">
        <h3 class="card-title">{{ $title ?? 'My performance' }} · {{ now()->format('F') }}</h3>
        <a href="{{ route('performance.index') }}" class="text-xs font-semibold text-aqua-600 hover:underline">Details</a>
    </div>
    <div class="mt-4 flex items-center gap-5">
        @php $total = $score['total']; $dash = round($total * 2.64, 1); @endphp
        <div class="relative size-28 shrink-0">
            <svg viewBox="0 0 100 100" class="size-28 -rotate-90">
                <circle cx="50" cy="50" r="42" fill="none" stroke="currentColor" stroke-width="10" class="text-brand-100" />
                <circle cx="50" cy="50" r="42" fill="none" stroke="currentColor" stroke-width="10" stroke-linecap="round" stroke-dasharray="{{ $dash }} 264" class="{{ $total >= 80 ? 'text-emerald-500' : ($total >= 60 ? 'text-aqua-400' : 'text-rust-500') }}" />
            </svg>
            <div class="absolute inset-0 flex flex-col items-center justify-center">
                <span class="font-display text-3xl font-semibold text-brand-900">{{ $total }}</span>
                <span class="text-[11px] text-brand-500">of 100</span>
            </div>
        </div>
        <div class="min-w-0 flex-1 space-y-2">
            @foreach ($score['components'] as $scorePart)
                <div>
                    <div class="flex justify-between text-xs"><span class="truncate text-brand-600">{{ $scorePart['label'] }}</span><span class="font-semibold text-brand-800">{{ $scorePart['value'] }}</span></div>
                    <x-progress :value="$scorePart['value']" class="mt-1 h-1.5" />
                </div>
            @endforeach
        </div>
    </div>
</div>
