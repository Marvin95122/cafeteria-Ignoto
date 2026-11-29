<section class="report-panel" aria-labelledby="comparison-title">
    <h2 id="comparison-title">Comparación con el periodo anterior</h2>
    <p class="report-note">Referencia <strong>{{ $comparisonPeriod }}</strong>. Mismo número de días con los mismos criterios de consulta.</p>
    @isset($comparisonScope)
        <p class="report-note">{{ $comparisonScope }}</p>
    @endisset
    <div class="report-table-scroll" tabindex="0" role="region" aria-label="Comparación de indicadores">
        @include('reports.partials.comparison-table')
    </div>
    <p class="report-note mt-2">El guion indica un dato pendiente o un porcentaje sin base positiva.</p>
</section>
