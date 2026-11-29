<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $heading }}</title>
    @include('reports.partials.pdf-style')
</head>
<body>
    <footer class="pdf-footer">IGNOTO Café · {{ $generatedAt }}</footer>
    @include('reports.partials.pdf-heading')
    <table class="pdf-kpis">
        <tr>
            @foreach($metrics as $metric)
                <td>{{ $metric['label'] }}
                    <strong>{{ \App\Support\ExecutiveReport::format($metric['value'], $metric['unit']) }}</strong>
                    <small>{{ $metric['note'] }}</small>
                </td>
            @endforeach
        </tr>
    </table>
    <p class="pdf-note">{{ $observation }}</p>
    @include('reports.partials.pdf-comparison')

    <div class="pdf-no-split">
        <div class="pdf-section-title">{{ $chart['title'] }}</div>
        @include('reports.partials.bar-chart')
    </div>
    @foreach($tables as $table)
        @include('reports.partials.data-table', ['tableClass' => 'pdf-table', 'printTitle' => true])
    @endforeach
</body>
</html>
