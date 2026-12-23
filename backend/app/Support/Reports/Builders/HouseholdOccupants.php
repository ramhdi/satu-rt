<?php

namespace App\Support\Reports\Builders;

use App\Enums\ResidentStatus;
use App\Models\HouseholdUnit;
use App\Support\Reports\ReportData;
use App\Support\Reports\ReportTable;
use Carbon\CarbonImmutable;

/** R4 Daftar warga per rumah: each house with its active occupants (vacant houses say so). */
final class HouseholdOccupants
{
    public function build(CarbonImmutable $today): ReportData
    {
        $units = HouseholdUnit::query()
            ->with(['residents' => fn ($q) => $q->where('status', ResidentStatus::Active->value)->with('person')])
            ->orderByRaw('lower(coalesce(label, address))')->orderBy('id')->get();

        $rows = [];
        $people = 0;
        foreach ($units as $unit) {
            $names = $unit->residents->map(fn ($r) => $r->person->full_name ?? '-')->sort()->values()->all();
            $people += count($names);
            $rows[] = [$unit->label ?? '-', $unit->address, $unit->owner_name ?? '-', $names === [] ? '(kosong)' : implode('; ', $names), count($names)];
        }

        return new ReportData('r4', 'Daftar Warga per Rumah', 'Keadaan per '.$today->translatedFormat('j F Y').' — '.$units->count().' rumah', [
            new ReportTable('Rumah dan penghuninya', ['Sebutan', 'Alamat', 'Pemilik', 'Penghuni', 'Jumlah'], $rows, ['Jumlah', '', '', '', $people]),
        ], landscape: true);
    }
}
