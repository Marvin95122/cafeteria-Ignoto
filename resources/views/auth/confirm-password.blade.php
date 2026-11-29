<x-guest-layout>
    <x-slot:title>Confirmar contraseña</x-slot:title>

    <div>
        <h1 class="text-3xl font-bold text-amber-900">Confirmar contraseña</h1>
        <p class="mt-2 text-sm text-stone-600">Escribe tu contraseña actual para continuar.</p>
    </div>

    <form method="POST" action="{{ route('password.confirm') }}" class="space-y-4">
        @csrf
        <x-auth.field name="password" label="Contraseña actual" type="password" autocomplete="current-password" required autofocus />
        <x-auth.submit>Confirmar contraseña</x-auth.submit>
    </form>

    <a href="{{ route('dashboard') }}" class="inline-block text-sm font-semibold text-amber-900 underline">Regresar</a>
</x-guest-layout>
