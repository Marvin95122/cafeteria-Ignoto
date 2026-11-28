<header class="pdf-report-head">
    <table>
        <tr>
            @if($logoBase64)
                <td style="width: 125pt"><img class="pdf-logo" src="{{ $logoBase64 }}" alt="IGNOTO Café de especialidad"></td>
            @endif
            <td>
                <h1>{{ $heading }}</h1>
                <p>Periodo analizado <strong>{{ $periodLabel }}</strong></p>
            </td>
            <td class="pdf-meta" style="width: 170pt">
                <div><strong>Generado por</strong> {{ $generatedBy }}</div>
                <div><strong>Fecha de generación</strong> {{ $generatedAt }}</div>
                @foreach($filterSummary as $label => $value)
                    <div><strong>{{ $label }}</strong> {{ $value }}</div>
                @endforeach
            </td>
        </tr>
    </table>
</header>
