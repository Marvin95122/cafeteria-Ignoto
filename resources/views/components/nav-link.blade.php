@props(['active' => false])

<a @if($active) aria-current="page" @endif
   {{ $attributes->class([
       'inline-flex items-center border-b-2 px-2 text-sm font-semibold focus-visible:outline focus-visible:outline-amber-700',
       'border-amber-700 text-amber-900' => $active,
       'border-transparent text-stone-600 hover:border-stone-300 hover:text-stone-900' => ! $active,
   ]) }}>
    {{ $slot }}
</a>
