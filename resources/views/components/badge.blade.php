@props(['tone' => 'gray'])
@php
    $tones = [
        'gray' => 'bg-brand-100 text-brand-600',
        'teal' => 'bg-brand-800 text-white',
        'aqua' => 'bg-aqua-100 text-aqua-600',
        'rust' => 'bg-rust-100 text-rust-600',
        'green' => 'bg-emerald-100 text-emerald-700',
        'amber' => 'bg-amber-100 text-amber-700',
        'red' => 'bg-red-100 text-red-700',
    ];
@endphp
<span {{ $attributes->merge(['class' => 'badge '.($tones[$tone] ?? $tones['gray'])]) }}>{{ $slot }}</span>
