@props(['user', 'size' => 'md'])
@php
    $sizes = ['xs' => 'size-6 text-[10px]', 'sm' => 'size-8 text-xs', 'md' => 'size-10 text-sm', 'lg' => 'size-14 text-lg', 'xl' => 'size-20 text-2xl'];
    $palette = ['bg-brand-700', 'bg-rust-500', 'bg-aqua-600', 'bg-brand-500', 'bg-rust-700', 'bg-brand-900'];
    $color = $palette[$user->id % count($palette)];
@endphp
@if ($user->avatarUrl())
    <img src="{{ $user->avatarUrl() }}" alt="{{ $user->name }}" {{ $attributes->merge(['class' => "{$sizes[$size]} shrink-0 rounded-full object-cover ring-2 ring-white"]) }}>
@else
    <span {{ $attributes->merge(['class' => "{$sizes[$size]} {$color} inline-flex shrink-0 items-center justify-center rounded-full font-semibold text-white ring-2 ring-white"]) }} title="{{ $user->name }}">{{ $user->initials() }}</span>
@endif
