{{-- This week's pay estimate: what the week's published shifts pay, and what has been earned so far. --}}
@php
    use App\Support\Money;
    $progress = $weekPay['expected'] > 0 ? min(100, (int) round($weekPay['earned'] / $weekPay['expected'] * 100)) : 0;
@endphp
<div class="card p-5">
    <div class="flex items-start justify-between gap-3">
        <div>
            <h2 class="card-title">This week's pay</h2>
            <p class="text-xs text-brand-500">{{ $weekPay['from']->format('D j M') }} – {{ $weekPay['to']->format('D j M') }} · estimate before tax</p>
        </div>
        <span class="inline-flex size-9 items-center justify-center rounded-xl bg-emerald-100 text-emerald-700"><x-icon name="currency" class="size-5" /></span>
    </div>

    @if ($weekPay['rate'] <= 0)
        <p class="mt-4 rounded-lg bg-brand-50 px-3 py-2.5 text-sm text-brand-600">Your hourly rate hasn't been set yet. Ask HR to add it to your profile to see your pay here.</p>
    @else
        <p class="font-display mt-4 text-3xl font-semibold text-brand-900">{{ Money::format($weekPay['expected']) }}</p>
        <p class="text-xs text-brand-500">
            @if ($weekPay['shifts'])
                expected for {{ $weekPay['shifts'] }} {{ Str::plural('shift', $weekPay['shifts']) }} ({{ rtrim(rtrim(number_format($weekPay['scheduled_hours'], 2), '0'), '.') }}h paid) at {{ Money::format($weekPay['rate']) }}/h
            @else
                no published shifts this week
            @endif
        </p>

        <div class="mt-4">
            <div class="flex items-baseline justify-between text-sm">
                <span class="text-brand-600">Earned so far</span>
                <span class="font-semibold text-brand-900">{{ Money::format($weekPay['earned']) }}</span>
            </div>
            <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-brand-100" role="progressbar" aria-valuenow="{{ $progress }}" aria-valuemin="0" aria-valuemax="100" aria-label="Earned so far">
                <div class="h-full rounded-full bg-emerald-500" style="width: {{ $progress }}%"></div>
            </div>
            <p class="mt-1.5 text-xs text-brand-500">{{ \App\Support\Duration::hm($weekPay['worked_seconds']) }} worked this week</p>
        </div>
    @endif
</div>
