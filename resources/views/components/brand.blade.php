@props(['dark' => true])
<a href="{{ route('dashboard') }}" {{ $attributes->merge(['class' => 'flex items-center gap-3']) }}>
    <span class="inline-flex size-11 items-center justify-center rounded-xl bg-white p-1 shadow-glow">
        <img src="{{ asset('images/brand/logo-mark.png') }}" alt="MetaLink Vision" class="h-full w-full object-contain">
    </span>
    <span class="leading-tight">
        <span class="font-display block text-[15px] font-semibold tracking-[0.12em] {{ $dark ? 'text-white' : 'text-brand-800' }}">METALINK <span class="text-aqua-400">VISION</span></span>
        <span class="block text-[11px] font-medium tracking-[0.2em] uppercase {{ $dark ? 'text-brand-200' : 'text-brand-500' }}">People &amp; HR</span>
    </span>
</a>
