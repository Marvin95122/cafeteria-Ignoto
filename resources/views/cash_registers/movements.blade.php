@php
    $movements = $register->movements->sortByDesc('id');
    $reversed = $movements->pluck('reversal_of_id')->filter()->flip();
    $input = 'mt-1 w-full rounded-xl border-stone-300 text-sm focus:border-amber-700 focus:ring-amber-700';
@endphp
<section id="movimientos" class="min-w-0 rounded-2xl border border-stone-200 bg-white p-4 sm:p-5 shadow-sm">
    <div class="flex flex-wrap justify-between items-start gap-3">
        <div>
            <h3 class="text-lg font-bold text-stone-800">Movimientos del turno</h3>
            <p class="text-xs text-stone-600">El saldo interno de tarjeta incluye ventas completadas y movimientos del turno.</p>
        </div>
        <dl class="flex flex-wrap gap-x-6 gap-y-2 text-xs text-stone-600">
            @foreach(['movement_cash_cents' => 'Cambio en efectivo', 'movement_card_cents' => 'Cambio en tarjeta', 'card_balance_cents' => 'Saldo interno de tarjeta'] as $key => $label)
                <div>
                    <dt>{{ $label }}</dt>
                    <dd class="font-bold text-lg tabular-nums text-stone-900">${{ \App\Support\Decimal::format($stats[$key]) }}</dd>
                </div>
            @endforeach
        </dl>
    </div>

    @if($movements->isNotEmpty())
        <div class="mt-3 max-h-96 overflow-y-auto divide-y divide-stone-200 text-sm">
            @foreach($movements as $entry)
                <article class="py-3">
                    <div class="flex flex-wrap justify-between gap-2">
                        <strong>#{{ $entry->id }} · {{ $entry->label() }}</strong>
                        <div class="flex flex-wrap gap-x-4 tabular-nums">
                            @foreach(['efectivo', 'tarjeta'] as $method)
                                @if($delta = $entry->delta($method))
                                    <span class="{{ $delta < 0 ? 'text-red-700' : 'text-green-700' }} font-bold">
                                        {{ ucfirst($method) }} {{ $delta > 0 ? '+' : '−' }}${{ \App\Support\Decimal::format(abs($delta)) }}
                                    </span>
                                @endif
                            @endforeach
                        </div>
                    </div>
                    <p class="mt-1 break-words">{{ $entry->concept }} · {{ $entry->reason }}</p>
                    <p class="mt-1 break-words text-xs text-stone-600">{{ $entry->user->name }} · {{ $entry->created_at->format('d/m/Y H:i:s') }}</p>
                    @if(isset($reversed[$entry->id]))
                        <span class="text-xs font-bold text-stone-500">Revertido</span>
                    @elseif($editable && !$entry->reversal_of_id && auth()->user()->role === 'admin')
                        <details class="mt-1">
                            <summary class="cursor-pointer text-amber-900 font-bold py-2">Corregir con un reverso</summary>
                            <form method="POST" action="{{ route('cash_registers.movements.reverse', $entry) }}"
                                  class="grid items-end gap-3 md:grid-cols-3" onsubmit="this.querySelector('button').disabled = true">
                                @csrf
                                <input type="hidden" name="cash_register_id" value="{{ $register->id }}">
                                <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                                <input type="hidden" name="correction" value="{{ $entry->id }}">
                                <label>Motivo del reverso
                                    <input name="reason" required minlength="5" maxlength="255" class="{{ $input }}">
                                </label>
                                <label>Tu contraseña
                                    <input name="admin_password" type="password" required autocomplete="current-password" class="{{ $input }}">
                                </label>
                                <button class="bg-red-700 text-white font-bold rounded-xl p-3 disabled:opacity-50">Revertir #{{ $entry->id }} por ${{ \App\Support\Decimal::format($entry->amount_cents) }}</button>
                            </form>
                        </details>
                    @endif
                </article>
            @endforeach
        </div>
    @endif
</section>
