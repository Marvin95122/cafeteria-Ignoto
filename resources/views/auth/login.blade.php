<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Iniciar sesión · IGNOTO Café</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-stone-950 text-stone-800 antialiased">
    <img src="{{ asset('images/FondoLogin.jpg') }}" alt="" fetchpriority="high"
         class="fixed inset-0 h-full w-full object-cover">
    <div class="fixed inset-0 bg-gradient-to-b from-stone-950/40 to-stone-950/65"></div>

    <main class="relative grid min-h-screen min-h-dvh place-items-center px-4 py-6">
        <section aria-labelledby="login-title" class="w-full max-w-[26rem] rounded-3xl bg-amber-50 px-6 py-8 shadow-2xl sm:px-10 sm:py-9">
            <img src="{{ asset(config('ignoto.logo')) }}" alt="IGNOTO Café de especialidad"
                 class="mx-auto h-auto w-44 max-w-full sm:w-48">
            <h1 id="login-title" class="mb-6 mt-4 text-center font-serif text-3xl font-semibold tracking-tight text-amber-950">
                Iniciar sesión
            </h1>

            @if (session('status'))
                <p role="status" class="mb-4 text-center text-sm font-medium text-green-800">{{ session('status') }}</p>
            @endif

            <form method="POST" action="{{ route('login') }}" class="space-y-5">
                @csrf
                <div>
                    <label for="email" class="block text-sm font-semibold">Correo electrónico</label>
                    <input id="email" name="email" type="email" autocomplete="email" required value="{{ old('email') }}"
                           class="mt-2 block w-full rounded-xl border-stone-300 bg-white px-4 py-3 focus:border-amber-600 focus:ring-amber-600"
                           placeholder="correo@ejemplo.com">
                    @error('email')
                        <p role="alert" class="mt-2 text-sm text-red-800">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="password" class="block text-sm font-semibold">Contraseña</label>
                    <input id="password" name="password" type="password" autocomplete="current-password" required
                           class="mt-2 block w-full rounded-xl border-stone-300 bg-white px-4 py-3 focus:border-amber-600 focus:ring-amber-600"
                           placeholder="••••••••">
                    @error('password')
                        <p role="alert" class="mt-2 text-sm text-red-800">{{ $message }}</p>
                    @enderror
                </div>
                <button type="submit"
                        class="w-full rounded-xl bg-amber-800 px-4 py-3.5 font-semibold text-white shadow-sm transition hover:bg-amber-900 focus-visible:ring-2 focus-visible:ring-amber-500 focus-visible:ring-offset-2">
                    Iniciar sesión
                </button>
                <p class="text-center">
                    <a href="{{ route('password.request') }}" class="py-2 text-sm font-semibold text-amber-800 underline-offset-4 hover:underline">
                        ¿Olvidaste tu contraseña?
                    </a>
                </p>
            </form>
        </section>
    </main>
</body>
</html>
