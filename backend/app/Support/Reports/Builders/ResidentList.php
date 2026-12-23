<?php

namespace App\Support\Reports\Builders;

use App\Enums\ResidentStatus;
use App\Models\Person;
use App\Models\Resident;
use App\Support\Documents\DocumentChecklist;
use App\Support\Reports\Labels;
use App\Support\Reports\ReportData;
use App\Support\Reports\ReportTable;
use App\Support\Reports\ResidentFilter;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * R5 filtered lists. `list` picks a ready-made list (voters, under_5, elderly, not_living_here,
 * documents) or `custom` for the resident list filters. The NIK is left out unless `include_nik` is set:
 * these lists get shared in chat apps.
 */
final class ResidentList
{
    public const LISTS = [
        'voters' => 'Daftar calon pemilih (17 tahun ke atas atau sudah menikah)',
        'under_5' => 'Daftar balita (di bawah 5 tahun)',
        'elderly' => 'Daftar lansia (60 tahun ke atas)',
        'not_living_here' => 'Daftar warga yang tidak tinggal di RT',
        'documents' => 'Daftar dokumen yang perlu ditagih',
        'custom' => 'Daftar warga',
    ];

    /** @param array<string, mixed> $params list, key (for documents), include_nik, and the resident filters */
    public function build(array $params, CarbonImmutable $today): ReportData
    {
        $list = (string) ($params['list'] ?? 'custom');
        if (! isset(self::LISTS[$list])) {
            throw ValidationException::withMessages(['list' => 'Jenis daftar tidak dikenal.']);
        }

        $filters = ['status' => ResidentStatus::Active->value, ...array_filter($params, fn ($v) => $v !== null && $v !== '')];
        $query = Resident::query()->with(['person', 'householdUnit']);
        $subtitle = self::LISTS[$list];

        match ($list) {
            'voters' => $query->whereHas('person', fn ($p) => $p->where(fn ($q) => $q
                ->whereDate('birth_date', '<=', $today->subYearsNoOverflow(17)->toDateString())
                ->orWhereIn('marital_status', ['married_registered', 'married_unregistered']))),
            'under_5' => $filters['age_max'] = 4,
            'elderly' => $filters['age_min'] = 60,
            'not_living_here' => $filters['lives_here'] = false,
            default => null,
        };

        if ($list === 'documents') {
            $key = (string) ($params['key'] ?? '');
            if (! in_array($key, DocumentChecklist::KEYS, true)) {
                throw ValidationException::withMessages(['key' => 'Pilih jenis dokumen: '.implode(', ', DocumentChecklist::KEYS).'.']);
            }
            $query = DocumentChecklist::residents($key, $today)->with(['person', 'householdUnit']);
            $subtitle .= ' — '.['kk_missing' => 'KK belum ada', 'ktp_missing' => 'KTP belum ada', 'kia_missing' => 'KIA belum ada', 'turning_17' => 'segera 17 tahun'][$key];
        }

        $residents = ResidentFilter::apply($query, $filters, $today)->get()
            ->sortBy(fn (Resident $r) => mb_strtolower($r->person->full_name ?? ''))->values();

        $withNik = filter_var($params['include_nik'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $columns = ['No.', 'Nama', ...($withNik ? ['NIK'] : []), 'JK', 'Tanggal lahir', 'Umur', 'Rumah', 'Alamat KTP/KK'];
        $rows = [];
        foreach ($residents as $i => $resident) {
            $person = $resident->person;
            assert($person instanceof Person);
            $rows[] = [
                $i + 1, $person->full_name, ...($withNik ? [$person->nik ?? '-'] : []),
                Labels::of('sex', $person->sex->value), $person->birth_date?->format('d-m-Y') ?? '-',
                $person->birth_date === null ? '-' : (int) $person->birth_date->diffInYears($today, true),
                $resident->householdUnit?->displayName() ?? '-',
                $resident->legal_address->value === 'in_rt' ? 'Di RT' : 'Di luar RT',
            ];
        }

        return new ReportData('r5', 'Daftar Warga', $subtitle.' — '.count($rows).' orang, per '.$today->translatedFormat('j F Y'), [new ReportTable('Daftar', $columns, $rows)], landscape: true);
    }
}
