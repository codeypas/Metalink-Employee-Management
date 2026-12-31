{{-- A menu badge: a fixed number, or "live:<key>" to follow a live counter (e.g. unread messages). --}}
@props(['count' => null])
@if (is_string($count) && str_starts_with($count, 'live:'))
    @php $key = substr($count, 5); @endphp
    <span x-show="$store.live.{{ $key }}" x-cloak x-text="$store.live.{{ $key }} > 99 ? '99+' : $store.live.{{ $key }}" {{ $attributes }}></span>
@elseif ($count)
    <span {{ $attributes }}>{{ $count }}</span>
@endif
