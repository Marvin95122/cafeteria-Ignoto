<x-guest-layout>
    <x-slot:title>Recuperar contraseña</x-slot:title>

    <div>
        <h1 class="text-3xl font-bold text-amber-900">Recuperar contraseña</h1>
        <p class="mt-2 text-sm text-stone-600">Escribe el correo de tu cuenta para recibir un enlace de restablecimiento.</p>
    </div>

    @if (session('status'))
        <p role="status" class="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
    @endif

    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        @csrf
        <x-auth.field name="email" label="Correo electrónico" type="email" :value="old('email')" autocomplete="email" required autofocus />
        <x-auth.submit>Enviar enlace de recuperación</x-auth.submit>
    </form>

    <a href="{{ route('login') }}" class="inline-block text-sm font-semibold text-amber-900 underline">Volver al inicio de sesión</a>
</x-guest-layout>
