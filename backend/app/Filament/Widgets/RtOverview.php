<?php

namespace App\Filament\Widgets;

use App\Enums\ResidentStatus;
use App\Models\HouseholdUnit;
use App\Models\Resident;
use App\Support\Documents\DocumentChecklist;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Home screen numbers: population and the document checklist (spec §9; reports come in M1S9). */
class RtOverview extends StatsOverviewWidget
{
    protected ?string $heading = 'Ringkasan RT';

    /** @return list<Stat> */
    protected function getStats(): array
    {
        $checklist = DocumentChecklist::counts();

        return [
            Stat::make('Warga aktif', Resident::query()->where('status', ResidentStatus::Active->value)->count()),
            Stat::make('Rumah berpenghuni', HouseholdUnit::query()->whereHas('residents', fn ($q) => $q->where('status', ResidentStatus::Active->value))->count()),
            Stat::make('KK belum ada', $checklist[DocumentChecklist::KK_MISSING])->description('Warga beralamat di RT tanpa dokumen KK'),
            Stat::make('KTP belum ada', $checklist[DocumentChecklist::KTP_MISSING])->description('Usia 17 tahun ke atas'),
            Stat::make('KIA belum ada', $checklist[DocumentChecklist::KIA_MISSING])->description('Usia di bawah 17 tahun'),
            Stat::make('Segera 17 tahun', $checklist[DocumentChecklist::TURNING_17])->description('Dalam 90 hari ke depan'),
        ];
    }
}
