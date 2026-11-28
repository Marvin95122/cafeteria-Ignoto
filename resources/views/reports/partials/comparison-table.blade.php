<table class="{{ $comparisonClass ?? 'report-data' }}" data-comparison>
    <thead>
        @if($pdfComparison ?? false)
            @include('reports.partials.pdf-table-heading', [
                'title' => 'Comparación con el periodo anterior',
                'columns' => 5,
                'notes' => array_filter([
                    'Referencia '.$comparisonPeriod.'. Mismo número de días. El guion indica un dato pendiente o un porcentaje sin base positiva.',
                    $comparisonScope ?? null,
                ]),
            ])
        @endif
        <tr>
            <th scope="col">Indicador</th>
            <th scope="col" class="number">Actual</th>
            <th scope="col" class="number">Anterior</th>
            <th scope="col" class="number">Variación</th>
            <th scope="col" class="number">Variación %</th>
        </tr>
    </thead>
    <tbody>
        @foreach($comparisonRows as $metric)
            <tr data-metric="{{ $metric['label'] }}" data-current="{{ $metric['current'] }}" data-previous="{{ $metric['previous'] }}">
                <th scope="row">{{ $metric['label'] }}</th>
                <td class="number">{{ \App\Support\ExecutiveReport::format($metric['current'], $metric['unit']) }}</td>
                <td class="number">{{ \App\Support\ExecutiveReport::format($metric['previous'], $metric['unit']) }}</td>
                <td class="number">{{ \App\Support\ExecutiveReport::format($metric['delta'], $metric['unit'], true) }}</td>
                <td class="number">{{ \App\Support\ExecutiveReport::format($metric['percent'], 'percent', true) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
