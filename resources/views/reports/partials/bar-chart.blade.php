@php($maximum = max(1, collect($chart['rows'])->max(1)))
@if(collect($chart['rows'])->contains(fn ($row) => $row[1] > 0))
    <div class="report-bar-chart" role="group" aria-label="{{ $chart['title'] }}">
        @foreach($chart['rows'] as [$label, $value])
            <div class="report-bar-row" data-chart-value="{{ $value }}">
                <div class="report-bar-title"><span>{{ $label }}</span><strong>{{ \App\Support\ExecutiveReport::format($value, $chart['unit']) }}</strong></div>
                <div class="report-bar-track" aria-hidden="true"><div class="report-bar-fill" style="width: {{ $value / $maximum * 100 }}%"></div></div>
            </div>
        @endforeach
    </div>
@else
    <p class="report-note">Sin actividad para graficar en este periodo.</p>
@endif
