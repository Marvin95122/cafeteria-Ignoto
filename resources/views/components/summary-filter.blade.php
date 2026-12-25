@props(['filter' => [], 'keys' => ['status'], 'anchor' => null])
@php
    $current = array_filter(request()->only($keys), fn ($v) => !in_array($v, [null, '', 'all', 'todos', 'todas'], true));
    $query = array_replace(request()->except([...$keys, 'page']), $filter);
    $href = url()->query(request()->url(), $query);
@endphp
<a href="{{ $href }}{{ $anchor ? '#'.$anchor : '' }}"
   @if($current == $filter) aria-current="true" @endif
   {{ $attributes->class([
       'block min-w-0 rounded-2xl transition hover:shadow-md focus-visible:ring-2 focus-visible:ring-amber-800 touch-manipulation',
       'ring-2 ring-amber-700 ring-offset-2' => $current == $filter,
   ]) }}>
    {{ $slot }}
</a>
