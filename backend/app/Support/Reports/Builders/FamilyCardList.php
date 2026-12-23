<?php

namespace App\Support\Reports\Builders;

use App\Models\FamilyCard;
use App\Support\Reports\Labels;
use App\Support\Reports\ReportData;
use App\Support\Reports\ReportTable;
use Carbon\CarbonImmutable;

/** R3 Daftar KK: each card with its current members and roles (one row per member). */
final class FamilyCardList
{
    public function build(CarbonImmutable $today): ReportData
    {
        $rows = [];
        $cards = FamilyCard::query()->inRt()
            ->with(['members' => fn ($q) => $q->whereNull('left_on')->orderByRaw('sequence nulls last')->orderBy('id'), 'members.person'])
            ->orderByRaw('lower(head_name)')->orderBy('id')->get();

        foreach ($cards as $card) {
            $head = [$card->family_card_number ?? '-', $card->head_name, $card->address.($card->is_partial ? ' (KK sebagian)' : '')];
            foreach ($card->members as $member) {
                $relationship = $member->relationship;
                $rows[] = [...$head, $member->person->full_name ?? '-', $relationship === null ? '-' : Labels::of('relationship', $relationship->value), $member->person->birth_date?->format('d-m-Y') ?? '-'];
            }
        }

        return new ReportData('r3', 'Daftar Kartu Keluarga', 'Keadaan per '.$today->translatedFormat('j F Y').' — '.$cards->count().' KK yang masih punya anggota aktif di RT', [
            new ReportTable('Kartu Keluarga dan anggotanya', ['Nomor KK', 'Kepala keluarga', 'Alamat', 'Nama anggota', 'Hubungan', 'Tanggal lahir'], $rows),
        ], landscape: true);
    }
}
