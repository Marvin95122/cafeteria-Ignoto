@php
    $retry = old('request_key') && !old('correction') && !$errors->has('request_key') && old('cash_register_id') == $register->id;
    $input = 'mt-1.5 block w-full min-w-0 rounded-xl border-stone-300 bg-white text-base font-normal sm:text-sm focus:border-amber-700 focus:ring-amber-700';
@endphp

<template x-data x-teleport="body">
    <x-modal name="Registrar movimiento" :show="$retry" maxWidth="lg" id="modal-movement" class="backdrop-blur-sm z-[60] overscroll-contain" style="display: none;">
        <div class="flex items-start justify-between gap-3 border-b border-stone-200 bg-stone-50 px-4 py-3 sm:px-6 sm:py-4">
            <div>
                <h3 class="font-serif text-lg font-bold text-amber-900 sm:text-xl">Registrar movimiento</h3>
                <p class="mt-1 text-xs text-stone-600">Ingreso, retiro o traspaso del turno actual.</p>
            </div>
            <button type="button" x-on:click="$dispatch('close-modal', 'Registrar movimiento')"
                    aria-label="Cerrar ventana" class="shrink-0 rounded-lg px-3 py-1 text-2xl leading-none text-stone-500 hover:bg-stone-200 hover:text-stone-800 focus-visible:ring-2 focus-visible:ring-amber-500">
                ×
            </button>
        </div>

        <form action="{{ route('cash_registers.movements.store') }}" method="POST" id="movement-form"
              class="flex flex-col gap-3 px-4 py-4 text-sm font-semibold text-stone-700 sm:gap-4 sm:px-6 sm:py-5"
              onsubmit="this.querySelector('button[type=submit]').disabled = true">
            @csrf
            <input type="hidden" name="cash_register_id" value="{{ $register->id }}">
            <input type="hidden" name="request_key" value="{{ $retry ? old('request_key') : \Illuminate\Support\Str::uuid() }}">

            @if($retry && $errors->any())
                <div role="alert" class="rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-sm font-normal text-red-800">
                    {{ $errors->first() }}
                </div>
            @endif

            <label class="block">Tipo de operación
                <select name="type" class="{{ $input }}" required>
                    <option value="">Elegir operación</option>
                    <option value="ingreso" @selected($retry && old('type') === 'ingreso')>Ingreso extraordinario</option>
                    <option value="egreso" @selected($retry && old('type') === 'egreso')>Egreso por retiro</option>
                    <option value="traspaso" @selected($retry && old('type') === 'traspaso')>Traspaso al otro medio</option>
                </select>
            </label>

            <fieldset>
                <legend>Medio de pago</legend>
                <div class="mt-2 grid grid-cols-2 gap-3">
                    @foreach(['efectivo' => ['Efectivo', '💵'], 'tarjeta' => ['Tarjeta', '💳']] as $method => [$label, $symbol])
                        <label class="min-w-0 cursor-pointer">
                            <input type="radio" name="method" value="{{ $method }}" required class="peer sr-only"
                                   @checked($retry && old('method') === $method)>
                            <span class="flex min-h-[64px] sm:min-h-[76px] flex-col items-center justify-center gap-1 rounded-xl border border-stone-300 bg-white px-2 py-2 text-center transition hover:border-amber-500 peer-checked:border-amber-700 peer-checked:bg-amber-100 peer-checked:text-amber-900 peer-focus-visible:ring-2 peer-focus-visible:ring-amber-500 peer-focus-visible:ring-offset-2">
                                <span aria-hidden="true" class="text-xl">{{ $symbol }}</span>
                                <span>{{ $label }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                <p class="mt-1.5 text-xs font-normal text-stone-500">Para un traspaso, selecciona el medio de origen.</p>
            </fieldset>

            <div class="grid min-w-0 gap-3 sm:grid-cols-2 sm:gap-4">
                <label class="block min-w-0">Importe en pesos
                    <input type="number" name="amount" value="{{ $retry ? old('amount') : '' }}" min="0.01" max="99999999.99" step="0.01" inputmode="decimal" required
                           placeholder="0.00" class="{{ $input }} tabular-nums">
                </label>
                <label class="block min-w-0">Concepto
                    <input name="concept" maxlength="120" required value="{{ $retry ? old('concept') : '' }}" class="{{ $input }}">
                </label>
            </div>
            <label class="block">Motivo
                <textarea name="reason" rows="2" minlength="5" maxlength="255" required class="{{ $input }} resize-y">{{ $retry ? old('reason') : '' }}</textarea>
            </label>
            <label class="block">Tu contraseña de confirmación
                <input type="password" name="admin_password" autocomplete="current-password" required class="{{ $input }}">
            </label>

            <p class="text-xs font-normal text-stone-600">Para compras o gastos operativos usa «Registrar gasto».</p>
            <div class="flex flex-wrap justify-end gap-2 border-t border-stone-200 pt-3">
                <button type="button" x-on:click="$dispatch('close-modal', 'Registrar movimiento')"
                        class="rounded-xl border border-stone-300 px-4 py-3 font-bold sm:px-5 text-stone-700 transition hover:bg-stone-50 focus-visible:ring-2 focus-visible:ring-amber-500">
                    Cancelar
                </button>
                <button type="submit" class="rounded-xl bg-amber-800 px-4 py-3 font-bold sm:px-5 text-white shadow-sm transition hover:bg-amber-900 focus-visible:ring-2 focus-visible:ring-amber-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">
                    Registrar movimiento
                </button>
            </div>
        </form>
    </x-modal>
</template>
