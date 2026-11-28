@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['type' => 'text'])->class('rounded-lg border-stone-300 shadow-sm focus:border-amber-500 focus:ring-amber-500 disabled:bg-stone-100') }}>
