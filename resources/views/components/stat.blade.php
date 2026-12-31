@props(['label', 'value', 'hint' => null, 'icon' => 'chart', 'tone' => 'teal', 'href' => null])
@php
    $tones = [
        'teal' => 'bg-brand-100 text-brand-800',
        'rust' => 'bg-rust-100 text-rust-600',
        'aqua' => 'bg-aqua-100 text-aqua-600',
        'green' => 'bg-emerald-100 text-emerald-700',
        'amber' => 'bg-amber-100 text-amber-700',
    ];
    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'card flex items-center gap-3 p-4 transition'.($href ? ' hover:-translate-y-0.5 hover:shadow-lg' : '')]) }}>
    <span class="{{ $tones[$tone] ?? $tones['teal'] }} inline-flex size-10 shrink-0 items-center justify-center rounded-xl">
        <x-icon :name="$icon" class="size-5" />
    </span>
    <div class="min-w-0">
        <p class="truncate text-xs font-medium text-brand-500" title="{{ $label }}">{{ $label }}</p>
        <p class="font-display truncate text-xl font-semibold text-brand-900">{{ $value }}</p>
        @if ($hint)
            <p class="mt-0.5 truncate text-xs text-brand-500">{{ $hint }}</p>
        @endif
    </div>
</{{ $tag }}>
