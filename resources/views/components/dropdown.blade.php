@props(['align' => 'right', 'width' => '48', 'contentClasses' => 'py-1 bg-white'])

@php
    $alignment = match ($align) {
        'left' => 'left-0 origin-top-left',
        'top' => 'origin-top',
        default => 'right-0 origin-top-right',
    };
    $size = match ($width) {
        '32' => 'w-32',
        '64' => 'w-64',
        default => 'w-48',
    };
@endphp

<div x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false"
     {{ $attributes->class('relative') }}>
    <div @click="open = !open">
        {{ $trigger }}
    </div>

    <div x-show="open" x-cloak @click="open = false"
         class="absolute z-50 mt-2 rounded-lg border border-stone-200 shadow-lg {{ $alignment }} {{ $size }} {{ $contentClasses }}">
        {{ $content ?? $slot }}
    </div>
</div>
