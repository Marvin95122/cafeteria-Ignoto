@props(['name', 'label', 'type' => 'text', 'value' => null])

<div>
    <label for="{{ $name }}" class="block text-sm font-medium text-stone-700">{{ $label }}</label>
    <input
        id="{{ $name }}"
        name="{{ $name }}"
        type="{{ $type }}"
        @if (is_string($value)) value="{{ $value }}" @endif
        {{ $attributes->class('mt-1 block w-full rounded-lg border-stone-300 px-3 py-2 text-stone-900 focus:border-amber-700 focus:ring-amber-700') }}
        @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
    >
    @error($name)
        <p id="{{ $name }}-error" class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>
    @enderror
</div>
