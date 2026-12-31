@props(['icon' => 'inbox', 'title' => 'Nothing here yet'])
<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center px-6 py-12 text-center']) }}>
    <span class="inline-flex size-12 items-center justify-center rounded-2xl bg-aqua-50 text-aqua-600"><x-icon :name="$icon" class="size-6" /></span>
    <p class="font-display mt-3 font-semibold text-brand-800">{{ $title }}</p>
    @if ($slot->isNotEmpty())
        <p class="mt-1 max-w-sm text-sm text-brand-500">{{ $slot }}</p>
    @endif
</div>
