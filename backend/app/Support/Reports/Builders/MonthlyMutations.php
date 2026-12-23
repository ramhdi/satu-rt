<?php

namespace App\Support\Reports\Builders;

use App\Support\Reports\PopulationMovement;
use App\Support\Reports\ReportData;
use App\Support\Reports\ReportTable;
use Carbon\CarbonImmutable;

/**
 * R2 Laporan mutasi penduduk bulanan. The numbers come from PopulationMovement; the layout is the
 * single Blade view `reports.r2-mutations`, to be replaced when the kelurahan/RW template arrives.
 */
final class MonthlyMutations
{
    private const LINES = [
        'opening' => 'Penduduk awal bulan',
        'births' => 'Lahir',
        'moved_in' => 'Pindah masuk',
        'deaths' => 'Meninggal',
        'moved_out' => 'Pindah keluar',
        'ending' => 'Penduduk akhir bulan',
    ];

    public function build(CarbonImmutable $month): ReportData
    {
        $data = (new PopulationMovement)->forMonth($month);

        $rows = [];
        foreach (self::LINES as $line => $label) {
            $row = [$label];
            foreach (['all', 'in_rt', 'elsewhere'] as $group) {
                array_push($row, $data[$group][$line]['male'], $data[$group][$line]['female'], $data[$group][$line]['total']);
            }
            $rows[] = $row;
        }

        $table = new ReportTable(
            'Mutasi penduduk',
            ['Keterangan', 'Semua: L', 'Semua: P', 'Semua: Jml', 'Warga tetap: L', 'Warga tetap: P', 'Warga tetap: Jml', 'Pendatang: L', 'Pendatang: P', 'Pendatang: Jml'],
            $rows,
        );

        return new ReportData('r2', 'Laporan Mutasi Penduduk', 'Bulan '.$month->translatedFormat('F Y'), [$table], 'reports.r2-mutations', landscape: true);
    }
}
