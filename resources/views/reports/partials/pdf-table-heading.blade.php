<tr><th class="pdf-table-title" colspan="{{ $columns }}">{{ $title }}</th></tr>
@if(!empty($notes))
    <tr>
        <th class="pdf-table-context" colspan="{{ $columns }}">
            @foreach($notes as $note)
                <div>{{ $note }}</div>
            @endforeach
        </th>
    </tr>
@endif
