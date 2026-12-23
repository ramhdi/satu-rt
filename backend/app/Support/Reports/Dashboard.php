<?php

namespace App\Support\Reports;

use App\Enums\ResidentStatus;
use App\Models\FamilyCard;
use App\Support\Documents\DocumentChecklist;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The numbers on the home screen (spec §9); used by `GET /dashboard` and the web panel. */
final class Dashboard
{
    /** @return array<string, mixed> */
    public function compute(?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $population = new Population($today);

        $active = $population->total();
        $livingHere = $population->active()->where('r.lives_here', true)->count();

        $units = DB::table('household_units')->whereNull('deleted_at')->count();
        $occupied = DB::table('residents as r')->whereNull('r.deleted_at')->where('r.status', ResidentStatus::Active->value)->whereNotNull('r.household_unit_id')->distinct()->count('r.household_unit_id');

        $cards = FamilyCard::query()->inRt()->count();

        $movement = (new PopulationMovement)->forMonth($today)['all'];
        $summary = $population->bySexAndAge('summary');

        return [
            'as_of' => $today->toDateString(),
            'residents' => ['active' => $active, 'living_here' => $livingHere, 'not_living_here' => $active - $livingHere, 'voters' => $population->voters()],
            'family_cards' => $cards,
            'household_units' => ['total' => $units, 'occupied' => $occupied, 'vacant' => max($units - $occupied, 0)],
            'by_sex' => [
                'male' => array_sum(array_column($summary, 'male')),
                'female' => array_sum(array_column($summary, 'female')),
            ],
            'by_age_group' => array_map(fn (array $c): int => $c['total'], $summary),
            'by_religion' => $population->by('p.religion', 'religion'),
            'by_legal_address' => $population->by('r.legal_address', 'legal_address'),
            'by_living_arrangement' => $population->by('r.living_arrangement', 'living_arrangement'),
            'month' => [
                'month' => $today->format('Y-m'),
                'births' => $movement['births']['total'],
                'deaths' => $movement['deaths']['total'],
                'moved_in' => $movement['moved_in']['total'],
                'moved_out' => $movement['moved_out']['total'],
            ],
            'documents_to_chase' => DocumentChecklist::counts($today),
        ];
    }
}
