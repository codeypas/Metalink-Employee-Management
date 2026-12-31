@props(['label' => null, 'name', 'value' => null, 'rows' => 3])
<div {{ $attributes->only('class') }}>
    @if ($label)
        <label for="{{ $attributes->get('id', $name) }}" class="label">{{ $label }}</label>
    @endif
    <textarea name="{{ $name }}" id="{{ $attributes->get('id', $name) }}" rows="{{ $rows }}" {{ $attributes->except(['class', 'id'])->merge(['class' => 'input']) }}>{{ old($name, $value) }}</textarea>
    @error($name)
        <p class="mt-1 text-xs font-medium text-rust-600">{{ $message }}</p>
    @enderror
</div>
