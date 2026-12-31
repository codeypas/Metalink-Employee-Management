@props(['title', 'subtitle' => null])
<div class="mb-5 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
    <div>
        <h1 class="font-display text-2xl font-semibold text-brand-900 sm:text-[1.7rem]">{{ $title }}</h1>
        @if ($subtitle)
            <p class="mt-1 text-sm text-brand-500">{{ $subtitle }}</p>
        @endif
    </div>
    @if ($slot->isNotEmpty())
        <div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>
    @endif
</div>
