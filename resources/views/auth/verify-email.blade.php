<x-guest-layout>
    <x-slot:title>Verificar correo electrónico</x-slot:title>

    <div>
        <h1 class="text-3xl font-bold text-amber-900">Verificar correo electrónico</h1>
        <p class="mt-2 text-sm text-stone-600">Solicita un enlace para confirmar el correo de tu cuenta.</p>
    </div>

    @if (session('status') === 'verification-link-sent')
        <p role="status" class="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">Enviamos un enlace de verificación a tu correo.</p>
    @endif

    <form method="POST" action="{{ route('verification.send') }}">
        @csrf
        <x-auth.submit>Enviar enlace de verificación</x-auth.submit>
    </form>

    <div class="flex flex-wrap items-center gap-4">
        <a href="{{ route('profile.edit') }}" class="text-sm font-semibold text-amber-900 underline">Volver a mi perfil</a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="text-sm font-semibold text-stone-700 underline">Cerrar sesión</button>
        </form>
    </div>
</x-guest-layout>
