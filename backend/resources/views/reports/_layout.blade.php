@php
    /** @var \App\Models\Setting $setting */
    $place = collect([
        $setting->rt_number ? 'RT '.$setting->rt_number : null,
        $setting->rw_number ? 'RW '.$setting->rw_number : null,
        $setting->village ? 'Kel./Desa '.$setting->village : null,
        $setting->district ? 'Kec. '.$setting->district : null,
        $setting->city,
        $setting->province,
    ])->filter()->implode(', ');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $report->title }}</title>
    <style>
        @page { margin: 18mm 14mm 16mm 14mm; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 9pt; color: #111; }
        h1 { font-size: 13pt; margin: 0; text-align: center; text-transform: uppercase; }
        .place { text-align: center; margin: 2px 0 0; }
        .subtitle { text-align: center; margin: 2px 0 12px; color: #333; }
        h2 { font-size: 10pt; margin: 14px 0 4px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        th, td { border: 1px solid #555; padding: 3px 5px; vertical-align: top; }
        th { background: #e8e8e8; text-align: left; }
        td.num { text-align: right; }
        tr.footer td { font-weight: bold; background: #f3f3f3; }
        .signature { margin-top: 28px; width: 100%; page-break-inside: avoid; }
        .signature td { border: 0; width: 50%; text-align: center; padding-top: 0; }
        .note { font-size: 8pt; color: #555; margin-top: 8px; }
    </style>
</head>
<body>
    <h1>{{ $report->title }}</h1>
    <p class="place">{{ $place !== '' ? $place : 'Satu RT' }}</p>
    <p class="subtitle">{{ $report->subtitle }}</p>

    @yield('content')

    <table class="signature">
        <tr>
            <td>&nbsp;</td>
            <td>
                {{ $setting->city ? $setting->city.', ' : '' }}{{ $generatedOn }}<br>
                Ketua RT {{ $setting->rt_number }}<br><br><br><br>
                <strong><u>{{ $setting->rt_head_name ?? '................................' }}</u></strong>
            </td>
        </tr>
    </table>
</body>
</html>
