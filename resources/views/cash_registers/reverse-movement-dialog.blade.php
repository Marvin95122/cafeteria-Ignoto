@php
    $name = 'Revertir movimiento #'.$entry->id;
    $retry = $errors->any() && old('request_key') && !$errors->has('request_key')
        && old('cash_register_id') == $register->id && old('correction') == $entry->id;
    $input = 'mt-1.5 block w-full min-w-0 rounded-xl border-stone-300 bg-white text-base font-normal sm:text-sm focus:border-amber-700 focus:ring-amber-700';
@endphp

<template x-data x-teleport="body">
    <x-modal :name="$name" :show="$retry" maxWidth="lg" id="reverse-movement-{{ $entry->id }}" class="backdrop-blur-sm z-[60] overscroll-contain" style="display: none;">
        <div class="flex items-start justify-between gap-3 border-b border-stone-200 bg-stone-50 px-4 py-3 sm:px-6 sm:py-4">
            <div>
                <h3 class="font-serif text-lg font-bold text-amber-900 sm:text-xl">{{ $name }}</h3>
                <p class="mt-1 text-xs text-stone-600">Corrige el saldo sin eliminar el movimiento original.</p>
            </div>
            <button type="button" x-on:click="$dispatch('close-modal', @js($name))"
                    aria-label="Cerrar ventana" class="shrink-0 rounded-lg px-3 py-1 text-2xl leading-none text-stone-500 hover:bg-stone-200 hover:text-stone-800 focus-visible:ring-2 focus-visible:ring-amber-500">
                ×
            </button>
        </div>

        <form method="POST" action="{{ route('cash_registers.movements.reverse', $entry) }}" id="reverse-movement-form-{{ $entry->id }}"
              class="flex flex-col gap-4 px-4 py-4 text-sm font-semibold text-stone-700 sm:px-6 sm:py-5"
              x-effect="if (!open) $el.querySelector('[name=admin_password]').value = ''"
              onsubmit="this.querySelector('button[type=submit]').disabled = true">
            @csrf
            <input type="hidden" name="cash_register_id" value="{{ $register->id }}">
            <input type="hidden" name="request_key" value="{{ $retry ? old('request_key') : \Illuminate\Support\Str::uuid() }}">
            <input type="hidden" name="correction" value="{{ $entry->id }}">

            @if($retry)
                <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-sm font-normal text-red-800">
                    {{ $errors->first() }}
                </div>
            @endif

            <div class="min-w-0 rounded-xl border border-stone-200 bg-stone-50 p-3">
                <p class="break-words font-bold text-stone-800">{{ $entry->label() }}</p>
                <p class="mt-1 break-words text-xs font-normal text-stone-600">{{ $entry->concept }}</p>
                <p class="mt-3 text-xs text-stone-600">Efecto del reverso</p>
                <dl class="mt-1 grid grid-cols-2 gap-2">
                    @foreach(['efectivo', 'tarjeta'] as $method)
                        @php($delta = -$entry->delta($method))
                        <div class="min-w-0 rounded-lg bg-white px-3 py-2">
                            <dt class="text-xs font-normal text-stone-600">{{ ucfirst($method) }}</dt>
                            <dd class="mt-1 break-words font-bold tabular-nums {{ $delta < 0 ? 'text-red-700' : ($delta > 0 ? 'text-green-700' : 'text-stone-400') }}">
                                @if($delta)
                                    {{ $delta > 0 ? '+' : '−' }}${{ \App\Support\Decimal::format(abs($delta)) }}
                                @else
                                    —
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </div>

            <label class="block">Motivo del reverso
                <textarea name="reason" rows="2" minlength="5" maxlength="255" required class="{{ $input }} resize-y">{{ $retry ? old('reason') : '' }}</textarea>
            </label>
            <label class="block">Tu contraseña de confirmación
                <input name="admin_password" type="password" required autocomplete="current-password" class="{{ $input }}">
            </label>

            <div class="flex flex-wrap justify-end gap-2 border-t border-stone-200 pt-3">
                <button type="button" x-on:click="$dispatch('close-modal', @js($name))"
                        class="rounded-xl border border-stone-300 px-4 py-3 font-bold text-stone-700 transition hover:bg-stone-50 focus-visible:ring-2 focus-visible:ring-amber-500">
                    Cancelar
                </button>
                <button type="submit" class="rounded-xl bg-red-700 px-4 py-3 font-bold text-white shadow-sm transition hover:bg-red-800 focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">
                    Confirmar reverso
                </button>
            </div>
        </form>
    </x-modal>
</template>
