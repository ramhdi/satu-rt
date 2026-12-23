<?php

namespace App\Support\Reports\Builders;

use App\Support\Reports\AgeBands;
use App\Support\Reports\Labels;
use App\Support\Reports\Population;
use App\Support\Reports\ReportData;
use App\Support\Reports\ReportTable;
use Carbon\CarbonImmutable;

/** R1 Rekap penduduk: active residents by sex and age, religion, marital status, education, legal address, living arrangement. */
final class PopulationSummary
{
    public function build(CarbonImmutable $today): ReportData
    {
        $population = new Population($today);

        $ageRows = [];
        $male = $female = $total = 0;
        foreach ($population->bySexAndAge('detailed') as $band => $c) {
            if ($band === AgeBands::UNKNOWN && $c['total'] === 0) {
                continue;
            }
            $ageRows[] = [AgeBands::label($band), $c['male'], $c['female'], $c['total']];
            $male += $c['male'];
            $female += $c['female'];
            $total += $c['total'];
        }

        $tables = [new ReportTable('Menurut kelompok umur dan jenis kelamin', ['Kelompok umur', 'Laki-laki', 'Perempuan', 'Jumlah'], $ageRows, ['Jumlah', $male, $female, $total])];

        foreach ([
            ['Menurut agama', 'p.religion', 'religion'],
            ['Menurut status perkawinan', 'p.marital_status', 'marital_status'],
            ['Menurut pendidikan', 'p.education', 'education'],
            ['Menurut alamat KTP/KK', 'r.legal_address', 'legal_address'],
            ['Menurut status tempat tinggal', 'r.living_arrangement', 'living_arrangement'],
        ] as [$title, $column, $group]) {
            $counts = $population->by($column, $group);
            $rows = [];
            foreach ($counts as $value => $n) {
                if ($n === 0 && $value === '') {
                    continue;
                }
                $rows[] = [Labels::of($group, (string) $value), $n];
            }
            $tables[] = new ReportTable($title, ['Keterangan', 'Jumlah'], $rows, ['Jumlah', array_sum($counts)]);
        }

        return new ReportData('r1', 'Rekapitulasi Penduduk', 'Keadaan per '.$today->translatedFormat('j F Y').' — warga berstatus aktif: '.$total, $tables);
    }
}
