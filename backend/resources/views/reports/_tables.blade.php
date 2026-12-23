@foreach ($report->tables as $table)
    @if (count($report->tables) > 1)
        <h2>{{ $table->title }}</h2>
    @endif
    <table>
        <thead>
            <tr>@foreach ($table->columns as $column)<th>{{ $column }}</th>@endforeach</tr>
        </thead>
        <tbody>
            @forelse ($table->rows as $row)
                <tr>@foreach ($row as $cell)<td @class(['num' => is_int($cell) || is_float($cell)])>{{ $cell }}</td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($table->columns) }}">Tidak ada data.</td></tr>
            @endforelse
            @if ($table->footer !== null)
                <tr class="footer">@foreach ($table->footer as $cell)<td @class(['num' => is_int($cell) || is_float($cell)])>{{ $cell }}</td>@endforeach</tr>
            @endif
        </tbody>
    </table>
@endforeach
