@if($order->discount_percent)
    <p class="mt-1 text-xs font-bold text-amber-800">
        Subtotal ${{ number_format($order->subtotalBeforeDiscount(), 2) }}
        · Descuento {{ $order->discount_percent }}% (−${{ number_format($order->discount_amount, 2) }})
        · Autorizó {{ $order->discountAuthorizer?->name ?? '#'.$order->discount_authorized_by }}
    </p>
@endif
@if($order->stateChanges->isNotEmpty() || $order->refunds->isNotEmpty())
    <details class="mt-2 text-xs text-stone-600">
        <summary class="cursor-pointer font-bold text-amber-800">Historial del ticket</summary>
        <ul class="mt-2 space-y-2 break-words">
            @foreach($order->stateChanges as $event)
                <li class="rounded-lg border border-stone-200 p-2">
                    <p class="font-bold">
                        {{ $event->operation === 'cancelacion' ? 'Cancelado' : 'Habilitado' }}
                        @if($event->inventory_action === 'devolver')
                            · {{ $event->operation === 'cancelacion' ? 'Insumos devueltos' : 'Insumos descontados' }}
                        @else
                            · {{ $event->operation === 'cancelacion' ? 'Merma registrada' : 'Consumo de la venta conservado' }}
                        @endif
                    </p>
                    <p>{{ $event->user->name ?? 'Usuario histórico' }} · {{ $event->created_at->format('d/m/Y H:i') }}</p>
                    <p>{{ $event->reason }}</p>
                    @if($event->pointMovements->isNotEmpty())
                        <ul class="mt-1 text-amber-800">
                            @foreach($event->pointMovements as $movement)
                                <li>
                                    {{ $movement->points > 0 ? '+' : '' }}{{ $movement->points }} puntos
                                    @switch($movement->type)
                                        @case('canje_restituido') · Canje devuelto @break
                                        @case('acumulacion_retirada') · Acumulación retirada @break
                                        @case('canje_reactivado') · Canje aplicado de nuevo @break
                                        @case('acumulacion_reactivada') · Acumulación recuperada @break
                                    @endswitch
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
            @foreach($order->refunds as $refund)
                @php($resolution = $refund->resolution)
                <li class="rounded-lg border border-stone-200 p-2">
                    @if($resolution?->kind === 'confirmado')
                        <p class="font-bold">Devolución por {{ $refund->method }} · ${{ \App\Support\Decimal::format($resolution->confirmed_cents) }}</p>
                        <p>{{ $resolution->user->name }} · {{ $resolution->created_at->format('d/m/Y H:i') }}</p>
                        @if($refund->method === 'efectivo' && $resolution->cash_register_id)
                            <p>Caja de desembolso #{{ $resolution->cash_register_id }}</p>
                        @elseif($resolution->reference)
                            <p>Referencia de terminal {{ $resolution->reference }}</p>
                        @endif
                    @elseif($resolution?->kind === 'cancelado')
                        <p class="font-bold">Solicitud anterior #{{ $refund->id }} cerrada sin desembolso</p>
                        <p>{{ $resolution->reason }}</p>
                        <p>{{ $resolution->user->name }} · {{ $resolution->created_at->format('d/m/Y H:i') }}</p>
                    @else
                        <p class="font-bold">Solicitud anterior #{{ $refund->id }} sujeta a revisión</p>
                    @endif
                    @if($refund->source === 'historico')
                        <p>Registró {{ $refund->requester->name }} · {{ $refund->created_at->format('d/m/Y H:i') }} · ${{ \App\Support\Decimal::format($refund->requested_cents) }}</p>
                        <p>{{ $refund->reason }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    </details>
@endif
