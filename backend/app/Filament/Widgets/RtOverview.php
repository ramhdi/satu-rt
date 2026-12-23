<?php

namespace App\Filament\Widgets;

use App\Support\Reports\Dashboard;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Home screen numbers: the same service as `GET /api/v1/dashboard` (spec §9), so panel and app never disagree. */
class RtOverview extends StatsOverviewWidget
{
    protected ?string $heading = 'Ringkasan RT';

    /** @return list<Stat> */
    protected function getStats(): array
    {
        $d = (new Dashboard)->compute();

        return [
            Stat::make('Warga aktif', $d['residents']['active'])->description($d['residents']['living_here'].' tinggal di RT, '.$d['residents']['not_living_here'].' tinggal di luar'),
            Stat::make('Kartu Keluarga', $d['family_cards'])->description('Masih punya anggota aktif'),
            Stat::make('Rumah berpenghuni', $d['household_units']['occupied'])->description($d['household_units']['vacant'].' rumah kosong dari '.$d['household_units']['total']),
            Stat::make('Mutasi bulan ini', $d['month']['births'] + $d['month']['moved_in'] + $d['month']['deaths'] + $d['month']['moved_out'])
                ->description("Lahir {$d['month']['births']}, masuk {$d['month']['moved_in']}, meninggal {$d['month']['deaths']}, keluar {$d['month']['moved_out']}"),
            Stat::make('KK belum ada', $d['documents_to_chase']['kk_missing'])->description('Warga beralamat di RT tanpa dokumen KK'),
            Stat::make('KTP belum ada', $d['documents_to_chase']['ktp_missing'])->description('Usia 17 tahun ke atas'),
            Stat::make('KIA belum ada', $d['documents_to_chase']['kia_missing'])->description('Usia di bawah 17 tahun'),
            Stat::make('Segera 17 tahun', $d['documents_to_chase']['turning_17'])->description('Dalam 90 hari ke depan'),
        ];
    }
}
