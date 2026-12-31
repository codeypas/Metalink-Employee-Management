@props(['dark' => true])
<a href="{{ route('dashboard') }}" {{ $attributes->merge(['class' => 'flex items-center gap-3']) }}>
    <span class="inline-flex size-11 items-center justify-center rounded-xl bg-white p-1 shadow-glow">
        <img src="{{ asset('images/brand/logo-mark.png') }}" alt="MetaLink Vision" class="size-full object-cover">
    </span>
    <span class="leading-tight">
        <span class="block text-[15px] font-semibold {{ $dark ? 'text-white' : 'text-brand-900' }}">MetaLink Vision</span>
        <span class="block text-xs {{ $dark ? 'text-brand-200' : 'text-brand-500' }}">People &amp; HR</span>
    </span>
</a>
