<header class="report-head">
    <div class="report-head-inner">
        <div>
            <a class="report-back" href="{{ route('reports.index') }}">← Todos los reportes</a>
            <h1>{{ $heading }}</h1>
            <p>Periodo analizado <strong>{{ $periodLabel }}</strong></p>
        </div>
        <div class="report-actions">
            <a href="{{ route("reports.{$routeSection}.excel", request()->except('page')) }}" class="report-action">Descargar Excel</a>
            <a href="{{ route("reports.{$routeSection}.pdf", request()->except('page')) }}" class="report-action primary">Descargar PDF</a>
        </div>
    </div>
    <dl class="report-context">
        @foreach($filterSummary as $label => $value)
            <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
        @endforeach
        <div><dt>Generado</dt><dd>{{ $generatedAt }} · {{ $generatedBy }}</dd></div>
    </dl>
</header>
@if($errors->any())
    <p class="report-alert" role="alert">{{ $errors->first() }}</p>
@endif
