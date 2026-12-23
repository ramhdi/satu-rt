{{--
    R2 Laporan Mutasi Penduduk Bulanan. The kelurahan/RW's official template is still to come (spec §9, §14):
    this is the only file to change when it arrives. $report->tables[0] holds the numbers, one row per line
    (opening, births, moved in, deaths, moved out, ending), three column groups (all, legal, newcomers) of L/P/Total.
--}}
@extends('reports._layout')
@section('content')
    @php $table = $report->tables[0]; @endphp
    <table>
        <thead>
            <tr>
                <th rowspan="2">Keterangan</th>
                <th colspan="3">Seluruh warga</th>
                <th colspan="3">Warga tetap (alamat KTP/KK di RT)</th>
                <th colspan="3">Pendatang (alamat di luar RT)</th>
            </tr>
            <tr>@for ($i = 0; $i < 3; $i++)<th>L</th><th>P</th><th>Jml</th>@endfor</tr>
        </thead>
        <tbody>
            @foreach ($table->rows as $row)
                <tr @class(['footer' => in_array($row[0], ['Penduduk awal bulan', 'Penduduk akhir bulan'], true)])>
                    @foreach ($row as $i => $cell)<td @class(['num' => $i > 0])>{{ $cell }}</td>@endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="note">Penduduk awal bulan termasuk data awal (warga yang sudah ada sebelum aplikasi dipakai). Pindah rumah di dalam RT tidak mengubah jumlah penduduk.</p>
@endsection
