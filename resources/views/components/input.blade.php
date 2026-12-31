@props(['label' => null, 'name', 'type' => 'text', 'value' => null, 'hint' => null])
<div {{ $attributes->only('class')->merge(['class' => '']) }}>
    @if ($label)
        <label for="{{ $attributes->get('id', $name) }}" class="label">{{ $label }}</label>
    @endif
    <input type="{{ $type }}" name="{{ $name }}" id="{{ $attributes->get('id', $name) }}" @if ($type !== 'file' && $type !== 'password') value="{{ old($name, $value) }}" @endif {{ $attributes->except(['class', 'id'])->merge(['class' => 'input']) }}>
    @if ($hint)
        <p class="mt-1 text-xs text-brand-500">{{ $hint }}</p>
    @endif
    @error($name)
        <p class="mt-1 text-xs font-medium text-rust-600">{{ $message }}</p>
    @enderror
</div>
