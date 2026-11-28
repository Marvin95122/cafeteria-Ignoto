@props(['active' => false])

<a @if($active) aria-current="page" @endif
   {{ $attributes->class([
       'block border-l-4 px-4 py-2 text-sm font-semibold focus-visible:outline focus-visible:outline-amber-700',
       'border-amber-700 bg-amber-50 text-amber-900' => $active,
       'border-transparent text-stone-600 hover:bg-stone-100 hover:text-stone-900' => ! $active,
   ]) }}>
    {{ $slot }}
</a>
