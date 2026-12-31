<div class="rounded-xl border border-brand-100 p-4">
    <div class="flex items-center justify-between gap-3">
        <div><p class="font-semibold text-brand-900">{{ $review->period }}</p><p class="text-xs text-brand-500">by {{ $review->reviewer?->name ?? '—' }} · {{ $review->created_at->format('M j, Y') }}</p></div>
        <div class="flex items-center gap-2"><span class="font-display text-2xl font-semibold text-brand-900">{{ number_format($review->overall, 1) }}</span><span class="text-xs text-brand-500">/ 5</span></div>
    </div>
    <div class="mt-3 grid grid-cols-2 gap-2 text-xs sm:grid-cols-4">
        @foreach (['quality' => 'Quality', 'productivity' => 'Productivity', 'teamwork' => 'Teamwork', 'initiative' => 'Initiative'] as $field => $label)
            <div class="rounded-lg bg-brand-50 px-2 py-1.5"><p class="text-brand-500">{{ $label }}</p><p class="font-semibold text-amber-500">{{ str_repeat('★', $review->{$field}) }}<span class="text-brand-200">{{ str_repeat('★', 5 - $review->{$field}) }}</span></p></div>
        @endforeach
    </div>
    @foreach (['strengths' => 'Strengths', 'improvements' => 'To improve', 'goals' => 'Goals'] as $field => $label)
        @if ($review->{$field})<p class="mt-3 text-sm"><span class="font-semibold text-brand-800">{{ $label }}:</span> <span class="text-brand-700">{{ $review->{$field} }}</span></p>@endif
    @endforeach
    <div class="mt-3 flex items-center justify-between">
        <x-status :value="$review->status" />
        @if ($review->user_id === auth()->id() && ! $review->acknowledged_at)
            <form method="POST" action="{{ route('reviews.acknowledge', $review) }}">@csrf<button class="btn-teal btn-sm"><x-icon name="check" class="size-4" /> Acknowledge</button></form>
        @elseif ($review->acknowledged_at)
            <span class="text-xs text-brand-500">Acknowledged {{ $review->acknowledged_at->format('M j') }}</span>
        @endif
    </div>
</div>
