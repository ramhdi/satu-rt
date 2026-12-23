<?php

namespace App\Support\Reports;

use App\Support\Reports\Builders\FamilyCardList;
use App\Support\Reports\Builders\HouseholdOccupants;
use App\Support\Reports\Builders\MonthlyMutations;
use App\Support\Reports\Builders\PopulationSummary;
use App\Support\Reports\Builders\ResidentList;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** The reports of spec §9 by id (`r1`…`r5`). */
final class ReportCatalog
{
    public const IDS = ['r1', 'r2', 'r3', 'r4', 'r5'];

    /**
     * @param  array<string, mixed>  $params  R2: `month` (Y-m). R5: `list`, `key`, `include_nik` and the resident filters
     */
    public function build(string $id, array $params = [], ?CarbonImmutable $today = null): ReportData
    {
        $today ??= CarbonImmutable::today();

        return match ($id) {
            'r1' => (new PopulationSummary)->build($today),
            'r2' => (new MonthlyMutations)->build($this->month($params, $today)),
            'r3' => (new FamilyCardList)->build($today),
            'r4' => (new HouseholdOccupants)->build($today),
            'r5' => (new ResidentList)->build($params, $today),
            default => throw ValidationException::withMessages(['report' => 'Laporan tidak dikenal.']),
        };
    }

    /** @param array<string, mixed> $params */
    private function month(array $params, CarbonImmutable $today): CarbonImmutable
    {
        $valid = Validator::make($params, ['month' => ['nullable', 'date_format:Y-m']])->validate();
        $month = isset($valid['month']) ? CarbonImmutable::parse($valid['month'].'-01')->startOfMonth() : $today->startOfMonth();

        if ($month->greaterThan($today)) {
            throw ValidationException::withMessages(['month' => 'Bulan laporan tidak boleh di masa depan.']);
        }

        return $month;
    }
}
