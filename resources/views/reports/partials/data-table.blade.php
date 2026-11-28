<table class="{{ $tableClass ?? 'report-data' }}">
    <thead>
        @if($printTitle ?? false)
            @include('reports.partials.pdf-table-heading', ['title' => $table['title'], 'columns' => count($table['headings'])])
        @endif
        <tr>
            @foreach($table['headings'] as $index => $heading)
                <th scope="col" class="{{ isset($table['formats'][$index]) ? 'number' : '' }}">{{ $heading }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse($table['rows'] as $row)
            <tr>
                @foreach($row as $index => $value)
                    <td class="{{ isset($table['formats'][$index]) ? 'number' : '' }}">
                        {{ isset($table['formats'][$index]) ? \App\Support\ExecutiveReport::format($value, $table['formats'][$index]) : $value }}
                    </td>
                @endforeach
            </tr>
        @empty
            <tr><td colspan="{{ count($table['headings']) }}">Sin registros para esta sección.</td></tr>
        @endforelse
    </tbody>
</table>
