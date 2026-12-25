@php
    $movements = $register->movements->sortByDesc('id');
    $reversed = $movements->pluck('reversal_of_id')->filter()->flip();
    $canReverse = $editable && auth()->user()->role === 'admin';
@endphp
<section id="movimientos" aria-labelledby="movements-heading" class="min-w-0 overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-amber-200 bg-amber-50 px-4 py-3 sm:px-6 sm:py-4">
        <div class="min-w-0">
            <h3 id="movements-heading" class="flex items-center gap-2 font-bold text-amber-900">
                <span aria-hidden="true">⇄</span> Movimientos del turno
            </h3>
            <p class="mt-1 text-xs text-amber-800">Ingresos, egresos, traspasos y reversos registrados durante el turno.</p>
        </div>
        <span class="rounded-full border border-amber-200 bg-white px-3 py-1 text-xs font-bold text-amber-900">
            {{ $movements->count() }} movimiento(s)
        </span>
    </div>

    <div class="border-b border-stone-200 px-4 py-3 sm:px-6 sm:py-4">
        <dl class="grid grid-cols-2 gap-2 sm:grid-cols-3 sm:gap-4">
            @foreach(['movement_cash_cents' => 'Cambio en efectivo', 'movement_card_cents' => 'Cambio en tarjeta', 'card_balance_cents' => 'Saldo interno de tarjeta'] as $key => $label)
                @php($value = $stats[$key])
                <div class="min-w-0 rounded-xl border border-stone-200 bg-stone-50 px-3 py-2.5 sm:px-4 {{ $key === 'card_balance_cents' ? 'col-span-2 sm:col-span-1' : '' }}">
                    <dt class="text-xs font-semibold text-stone-600">{{ $label }}</dt>
                    <dd class="mt-1 break-words text-base font-bold tabular-nums sm:text-lg {{ $value < 0 ? 'text-red-700' : ($key === 'card_balance_cents' ? 'text-amber-900' : ($value > 0 ? 'text-green-700' : 'text-stone-800')) }}">
                        {{ $value < 0 ? '−' : '' }}${{ \App\Support\Decimal::format(abs($value)) }}
                    </dd>
                </div>
            @endforeach
        </dl>
        <p class="mt-2 text-xs text-stone-500">El saldo interno de tarjeta incluye ventas completadas y movimientos del turno.</p>
    </div>

    @if($movements->isNotEmpty())
        <div class="max-h-[520px] overflow-auto" tabindex="0" role="region" aria-label="Historial de movimientos del turno">
            <table class="block w-full text-left text-sm xl:table" role="table">
                <thead class="sticky top-0 z-10 hidden border-b border-stone-200 bg-stone-50 text-xs uppercase tracking-wider text-stone-500 xl:table-header-group">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-bold">Hora / responsable</th>
                        <th scope="col" class="px-4 py-3 font-bold">Movimiento</th>
                        <th scope="col" class="px-4 py-3 font-bold">Concepto / motivo</th>
                        <th scope="col" class="px-4 py-3 text-right font-bold">Efectivo</th>
                        <th scope="col" class="px-4 py-3 text-right font-bold">Tarjeta</th>
                        <th scope="col" class="px-4 py-3 text-center font-bold">Acción / estado</th>
                    </tr>
                </thead>
                <tbody class="block divide-y divide-stone-200 xl:table-row-group">
                    @foreach($movements as $entry)
                        <tr data-movement-id="{{ $entry->id }}" class="grid min-w-0 grid-cols-2 gap-x-3 gap-y-2 px-4 py-3 transition hover:bg-stone-50 xl:table-row xl:p-0 {{ isset($reversed[$entry->id]) ? 'bg-red-50/30' : '' }}">
                            <td class="block min-w-0 break-words xl:table-cell xl:px-4 xl:py-3">
                                <span class="block text-xs font-bold text-stone-700">{{ $entry->created_at->format('d/m/Y h:i A') }}</span>
                                <span class="mt-1 block text-xs text-stone-500">{{ $entry->user->name ?? 'Usuario' }}</span>
                            </td>
                            <td class="block min-w-0 break-words xl:table-cell xl:px-4 xl:py-3">
                                <span class="block font-bold text-stone-800">#{{ $entry->id }}</span>
                                <span class="mt-1 block text-xs font-semibold text-amber-900">{{ $entry->label() }}</span>
                            </td>
                            <td class="col-span-2 block min-w-0 break-words xl:table-cell xl:px-4 xl:py-3">
                                <span class="block font-semibold text-stone-800">{{ $entry->concept }}</span>
                                <span class="mt-1 block text-xs text-stone-500">{{ $entry->reason }}</span>
                            </td>
                            @foreach(['efectivo', 'tarjeta'] as $method)
                                @php($delta = $entry->delta($method))
                                <td class="block min-w-0 rounded-lg bg-stone-50 px-3 py-2 xl:table-cell xl:rounded-none xl:bg-transparent xl:px-4 xl:py-3 xl:text-right">
                                    <span class="block text-xs text-stone-500 xl:hidden">{{ ucfirst($method) }}</span>
                                    <span class="block break-words font-bold tabular-nums {{ $delta < 0 ? 'text-red-700' : ($delta > 0 ? 'text-green-700' : 'text-stone-400') }}">
                                        @if($delta)
                                            {{ $delta > 0 ? '+' : '−' }}${{ \App\Support\Decimal::format(abs($delta)) }}
                                        @else
                                            —
                                        @endif
                                    </span>
                                </td>
                            @endforeach
                            <td class="col-span-2 block min-w-0 pt-1 xl:table-cell xl:px-4 xl:py-3 xl:text-center">
                                @if(isset($reversed[$entry->id]))
                                    <span class="inline-flex rounded-full border border-red-200 bg-red-50 px-3 py-1.5 text-xs font-bold text-red-700">Revertido</span>
                                @elseif($entry->reversal_of_id)
                                    <span class="inline-flex rounded-full border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs font-bold text-amber-900">Reverso registrado</span>
                                @elseif($canReverse)
                                    <button type="button" id="open-reverse-movement-{{ $entry->id }}" x-data
                                            x-on:click="$dispatch('open-modal', 'Revertir movimiento #{{ $entry->id }}')"
                                            aria-haspopup="dialog" aria-controls="reverse-movement-{{ $entry->id }}"
                                            class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-bold text-red-700 shadow-sm transition hover:bg-red-100 focus-visible:ring-2 focus-visible:ring-red-500"
                                            aria-label="Corregir con un reverso el movimiento #{{ $entry->id }}">Revertir</button>
                                @else
                                    <span class="inline-flex rounded-full border border-stone-200 bg-stone-50 px-3 py-1.5 text-xs font-bold text-stone-600">Registrado</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="px-4 py-8 text-center text-sm text-stone-400">No hay movimientos registrados en este turno.</p>
    @endif
</section>

@if($canReverse)
    @foreach($movements as $entry)
        @if(!isset($reversed[$entry->id]) && !$entry->reversal_of_id)
            @include('cash_registers.reverse-movement-dialog', ['register' => $register, 'entry' => $entry])
        @endif
    @endforeach
@endif
