<dl class="report-grid" aria-label="Indicadores principales">
    @foreach($metrics as $key => $metric)
        @php
            $target = in_array($key, $indicators ?? [], true)
                ? request()->fullUrlWithQuery(['detail' => $key]).'#detalle'
                : null;
            if (($section ?? null) === 'general') {
                $dates = ['period' => 'personalizado', 'from' => $from, 'to' => $to];
                $target = match ($key) {
                    'orders' => route('reports.sales', $dates + ['status' => 'completado']).'#tickets',
                    'vip' => route('reports.vip', $dates + ['detail' => 'buyers']).'#detalle',
                    default => null,
                };
            }
        @endphp
        <div class="report-kpi relative {{ $target && request('detail') === $key ? 'ring-2 ring-amber-700' : '' }}" data-indicator="{{ $metric['label'] }}" data-value="{{ $metric['value'] }}">
            <dt>
                @if($target)
                    <a class="underline underline-offset-4 after:absolute after:inset-0" href="{{ $target }}"
                       @if(request('detail') === $key) aria-current="true" @endif>{{ $metric['label'] }}</a>
                @else
                    {{ $metric['label'] }}
                @endif
            </dt>
            <dd>{{ $metric['value'] === null ? ($metric['empty'] ?? 'Sin registro') : \App\Support\ExecutiveReport::format($metric['value'], $metric['unit']) }}</dd>
            <dd>{{ $metric['note'] }}</dd>
        </div>
    @endforeach
</dl>
