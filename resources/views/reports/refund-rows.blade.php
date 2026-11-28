<table class="{{ ($pdfRefunds ?? false) ? 'pdf-table' : 'w-full text-left text-sm' }}" style="width: 100%; overflow-wrap: anywhere;">
    <thead>
        @if($pdfRefunds ?? false)
            @include('reports.partials.pdf-table-heading', [
                'title' => 'Devoluciones de dinero registradas',
                'columns' => 7,
                'notes' => [
                    'Por fecha de confirmación · Efectivo $'.$cashRefundTotal.' · Tarjeta $'.$cardRefundTotal,
                    'Los cortes se filtran por fecha de apertura. Una devolución puede aparecer aunque su turno de pago se haya abierto fuera del periodo. Las salidas en efectivo pertenecen a los gastos del turno que las pagó y no se suman dos veces.',
                ],
            ])
        @endif
        <tr>
            <th class="p-2">Fecha</th><th class="p-2">Ticket</th><th class="p-2">Turno</th><th class="p-2">Método</th>
            <th class="p-2">Importe</th><th class="p-2">Responsable</th><th class="p-2">Referencia</th>
        </tr>
    </thead>
    <tbody>
        @forelse($refundEntries as $entry)
            <tr class="border-t border-stone-100">
                <td class="p-2">{{ $entry->created_at->format('d/m/Y H:i') }}</td>
                <td class="p-2">#{{ $entry->refund->order_id }}</td>
                <td class="p-2">{{ $entry->cash_register_id ? '#'.$entry->cash_register_id : 'Fuera de turno' }}</td>
                <td class="p-2">{{ ucfirst($entry->refund->method) }}</td>
                <td class="p-2">${{ \App\Support\Decimal::format($entry->confirmed_cents) }}</td>
                <td class="p-2 break-words">{{ $entry->user->name }}</td>
                <td class="p-2 break-all">{{ $entry->reference ?? '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="7">Sin devoluciones de dinero registradas.</td></tr>
        @endforelse
    </tbody>
</table>
