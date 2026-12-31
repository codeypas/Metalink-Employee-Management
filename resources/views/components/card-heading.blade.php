{{-- The title row of a card: icon, title, optional subtitle and an optional "View all" link. --}}
@props(['icon', 'title', 'subtitle' => null, 'href' => null, 'link' => 'View all'])
<div {{ $attributes->merge(['class' => 'flex items-start justify-between gap-3']) }}>
    <div class="flex min-w-0 items-start gap-3">
        <x-icon :name="$icon" class="size-6 shrink-0 fill-aqua-200 text-aqua-600" />
        <div class="min-w-0">
            <h2 class="card-title">{{ $title }}</h2>
            @if ($subtitle)<p class="mt-0.5 text-xs text-brand-500">{{ $subtitle }}</p>@endif
        </div>
    </div>
    @if ($href)
        <a href="{{ $href }}" class="card-link">{{ $link }} <x-icon name="arrow-right" class="size-3.5" /></a>
    @endif
    {{ $slot }}
</div>
