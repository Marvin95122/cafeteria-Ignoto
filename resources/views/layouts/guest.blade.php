<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ?? 'Acceso' }} - Cafetería Ignoto</title>

        <!-- Fonts -->
        <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@700&family=Lato:wght@400;700&display=swap" rel="stylesheet">

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <style>
            h1, h2 { font-family: 'Playfair Display', serif; }
            body { font-family: 'Lato', sans-serif; }
        </style>
    </head>
    <body class="bg-stone-50 text-stone-900 antialiased">
        <main class="min-h-screen flex items-center justify-center p-6">
            <div class="w-full max-w-md space-y-6 rounded-2xl border border-stone-200 bg-white p-8 shadow-sm">
                <img src="{{ asset(config('ignoto.logo')) }}" alt="IGNOTO Café de especialidad" class="mx-auto h-24 w-auto object-contain rounded-xl">
                {{ $slot }}
            </div>
        </main>
    </body>
</html>
