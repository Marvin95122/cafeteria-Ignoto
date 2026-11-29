@props(['messages' => []])

@if(filled($messages))
    <ul {{ $attributes->class('space-y-1 text-sm text-red-700') }} role="alert">
        @foreach((array) $messages as $message)
            <li>{{ $message }}</li>
        @endforeach
    </ul>
@endif
