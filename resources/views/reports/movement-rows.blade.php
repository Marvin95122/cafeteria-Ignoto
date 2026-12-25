<table class="{{ ($pdfMovements ?? false) ? 'pdf-table' : 'w-full min-w-[760px] text-left text-sm' }}" style="width:100%; table-layout: fixed; word-wrap:break-word">
    <thead>
        @if($pdfMovements ?? false)
            @include('reports.partials.pdf-table-heading', [
                'title' => 'Movimientos de turno',
                'columns' => 6,
                'notes' => [
                    'Movimientos de efectivo $'.$movementCash.' · Movimientos de tarjeta $'.$movementCard.' · Saldo interno de tarjeta $'.$cardBalance,
                    'Turnos por fecha de apertura. Las columnas muestran el efecto de cada operación en ambos medios.',
                ],
            ])
        @endif
        <tr>
            <th class="p-2">Corte y fecha</th>
            <th class="p-2">Operación</th>
            <th class="p-2">Concepto y motivo</th>
            <th class="p-2">Responsable</th>
            <th class="p-2 text-right">Efectivo</th>
            <th class="p-2 text-right">Tarjeta</th>
        </tr>
    </thead>
    <tbody>
        @forelse($movementEntries as $entry)
            <tr class="border-t border-stone-100">
                <td class="p-2">#{{ $entry->cash_register_id }}<br>{{ $entry->created_at->format('d/m/Y H:i:s') }}</td>
                <td class="p-2">#{{ $entry->id }} · {{ $entry->label() }}</td>
                <td class="p-2">{{ $entry->concept }}<br>{{ $entry->reason }}</td>
                <td class="p-2">{{ $entry->user->name }}</td>
                @foreach(['efectivo', 'tarjeta'] as $method)
                    <td class="p-2 text-right">${{ \App\Support\Decimal::format($entry->delta($method)) }}</td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="6">Sin movimientos manuales en los turnos seleccionados.</td></tr>
        @endforelse
    </tbody>
</table>
