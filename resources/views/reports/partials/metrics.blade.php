<dl class="report-grid" aria-label="Indicadores principales">
    @foreach($metrics as $metric)
        <div class="report-kpi" data-indicator="{{ $metric['label'] }}" data-value="{{ $metric['value'] }}">
            <dt>{{ $metric['label'] }}</dt>
            <dd>{{ $metric['value'] === null ? ($metric['empty'] ?? 'Sin registro') : \App\Support\ExecutiveReport::format($metric['value'], $metric['unit']) }}</dd>
            <dd>{{ $metric['note'] }}</dd>
        </div>
    @endforeach
</dl>
