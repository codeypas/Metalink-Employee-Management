@props(['value', 'tone' => 'aqua'])
@php
    $bar = ['aqua' => 'bg-aqua-400', 'rust' => 'bg-rust-500', 'teal' => 'bg-brand-700', 'green' => 'bg-emerald-500'][$tone] ?? 'bg-aqua-400';
@endphp
<div {{ $attributes->merge(['class' => 'h-2 w-full overflow-hidden rounded-full bg-brand-100']) }}>
    <div class="{{ $bar }} h-full rounded-full transition-all" style="width: {{ max(0, min(100, $value)) }}%"></div>
</div>
