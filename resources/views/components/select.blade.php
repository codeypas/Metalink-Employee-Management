@props(['label' => null, 'name', 'options' => [], 'selected' => null, 'placeholder' => null])
@php $current = (string) old($name, $selected); @endphp
<div {{ $attributes->only('class') }}>
    @if ($label)
        <label for="{{ $attributes->get('id', $name) }}" class="label">{{ $label }}</label>
    @endif
    <select name="{{ $name }}" id="{{ $attributes->get('id', $name) }}" {{ $attributes->except(['class', 'id'])->merge(['class' => 'input']) }}>
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected($current === (string) $optionValue)>{{ $optionLabel }}</option>
        @endforeach
    </select>
    @error($name)
        <p class="mt-1 text-xs font-medium text-rust-600">{{ $message }}</p>
    @enderror
</div>
