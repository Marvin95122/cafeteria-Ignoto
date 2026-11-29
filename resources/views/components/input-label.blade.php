@props(['value' => null])

<label {{ $attributes->class('block text-sm font-semibold text-stone-700') }}>
    {{ $value ?? $slot }}
</label>
