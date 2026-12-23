<?php

namespace App\Support\Reports;

use App\Models\Resident;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The resident list filters of the API and of report R5, in one place. Ages are completed years
 * on `$today`: age n today = born on or before today minus n years.
 */
final class ResidentFilter
{
    /** Validation for the filters, shared by `GET /residents` and report R5. */
    public const RULES = [
        'search' => ['nullable', 'string', 'max:100'],
        'status' => ['nullable', 'in:active,moved_out,deceased'],
        'legal_address' => ['nullable', 'in:in_rt,elsewhere'],
        'living_arrangement' => ['nullable', 'in:own_home,rented_house,boarding,with_relatives,other'],
        'lives_here' => ['nullable', 'boolean'],
        'household_unit_id' => ['nullable', 'uuid'],
        'sex' => ['nullable', 'in:male,female'],
        'age_min' => ['nullable', 'integer', 'min:0', 'max:150'],
        'age_max' => ['nullable', 'integer', 'min:0', 'max:150'],
    ];

    /**
     * @param  Builder<Resident>  $query
     * @param  array<string, mixed>  $params  status, legal_address, living_arrangement, lives_here, household_unit_id, search, sex, age_min, age_max
     * @return Builder<Resident>
     */
    public static function apply(Builder $query, array $params, ?CarbonImmutable $today = null): Builder
    {
        $today ??= CarbonImmutable::today();
        $has = fn (string $key): bool => isset($params[$key]) && $params[$key] !== '';

        return $query
            ->when($has('status'), fn ($q) => $q->where('status', (string) $params['status']))
            ->when($has('legal_address'), fn ($q) => $q->where('legal_address', (string) $params['legal_address']))
            ->when($has('living_arrangement'), fn ($q) => $q->where('living_arrangement', (string) $params['living_arrangement']))
            ->when($has('lives_here'), fn ($q) => $q->where('lives_here', filter_var($params['lives_here'], FILTER_VALIDATE_BOOLEAN)))
            ->when($has('household_unit_id'), fn ($q) => $q->where('household_unit_id', (string) $params['household_unit_id']))
            ->when($has('search'), fn ($q) => $q->whereHas('person', fn ($p) => $p->whereRaw('lower(full_name) like ?', ['%'.mb_strtolower((string) $params['search']).'%'])))
            ->when($has('sex'), fn ($q) => $q->whereHas('person', fn ($p) => $p->where('sex', (string) $params['sex'])))
            ->when($has('age_min'), fn ($q) => $q->whereHas('person', fn ($p) => $p->whereDate('birth_date', '<=', $today->subYearsNoOverflow((int) $params['age_min'])->toDateString())))
            ->when($has('age_max'), fn ($q) => $q->whereHas('person', fn ($p) => $p->whereDate('birth_date', '>', $today->subYearsNoOverflow((int) $params['age_max'] + 1)->toDateString())));
    }
}
