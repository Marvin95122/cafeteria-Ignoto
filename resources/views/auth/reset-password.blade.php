<x-guest-layout>
    <x-slot:title>Restablecer contraseña</x-slot:title>

    <div>
        <h1 class="text-3xl font-bold text-amber-900">Restablecer contraseña</h1>
        <p class="mt-2 text-sm text-stone-600">Confirma el correo de tu cuenta y escribe una nueva contraseña.</p>
    </div>

    <form method="POST" action="{{ route('password.store') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        @error('token')
            <p class="text-sm text-red-700" role="alert">{{ $message }}</p>
        @enderror
        <x-auth.field name="email" label="Correo electrónico" type="email" :value="old('email', $request->query('email'))" autocomplete="email" required autofocus />
        <x-auth.field name="password" label="Nueva contraseña" type="password" autocomplete="new-password" required />
        <x-auth.field name="password_confirmation" label="Confirma la nueva contraseña" type="password" autocomplete="new-password" required />
        <x-auth.submit>Guardar contraseña</x-auth.submit>
    </form>

    <a href="{{ route('password.request') }}" class="inline-block text-sm font-semibold text-amber-900 underline">Solicitar otro enlace</a>
</x-guest-layout>
