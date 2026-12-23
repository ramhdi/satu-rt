<?php

namespace App\Support\Reports;

use App\Enums\ResidentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Counts over the active residents, shared by the dashboard and report R1 so both always agree.
 * Deleted persons and residents never count. Ages are completed years on `$today`.
 */
final class Population
{
    public function __construct(private readonly CarbonImmutable $today) {}

    /** @return Builder active residents joined with their person (`r` and `p`) */
    public function active(): Builder
    {
        return DB::table('residents as r')
            ->join('persons as p', 'p.id', '=', 'r.person_id')
            ->whereNull('r.deleted_at')->whereNull('p.deleted_at')
            ->where('r.status', ResidentStatus::Active->value);
    }

    public function total(): int
    {
        return $this->active()->count();
    }

    /**
     * Count per value of a column on `r` or `p`, every known value present (zero when none), nulls as ''.
     *
     * @param  literal-string  $column  e.g. `p.religion`
     * @return array<string, int>
     */
    public function by(string $column, string $labelGroup): array
    {
        $counts = array_fill_keys(array_keys(Labels::all($labelGroup)), 0);

        foreach ($this->active()->selectRaw("{$column} as value, count(*) as n")->groupByRaw($column)->get() as $row) {
            $counts[(string) ($row->value ?? '')] = (int) $row->n;
        }

        return $counts;
    }

    /**
     * Resident counts by sex and age band.
     *
     * @param  'detailed'|'summary'  $granularity
     * @return array<string, array{male: int, female: int, total: int}> band => counts, every band present
     */
    public function bySexAndAge(string $granularity = 'detailed'): array
    {
        $bands = [...($granularity === 'detailed' ? AgeBands::DETAILED : AgeBands::SUMMARY), AgeBands::UNKNOWN];
        $male = array_fill_keys($bands, 0);
        $female = array_fill_keys($bands, 0);

        $rows = $this->active()
            ->selectRaw('p.sex, case when p.birth_date is null then null else extract(year from age(?::date, p.birth_date))::int end as age, count(*) as n', [$this->today->toDateString()])
            ->groupByRaw('1, 2')
            ->get();

        foreach ($rows as $row) {
            $age = $row->age === null ? null : (int) $row->age;
            $band = $granularity === 'detailed' ? AgeBands::detailed($age) : AgeBands::summary($age);
            if ($row->sex === 'female') {
                $female[$band] += (int) $row->n;
            } else {
                $male[$band] += (int) $row->n;
            }
        }

        $result = [];
        foreach ($bands as $band) {
            $result[$band] = ['male' => $male[$band], 'female' => $female[$band], 'total' => $male[$band] + $female[$band]];
        }

        return $result;
    }

    /** Voters: 17 or older, or married (spec §9). */
    public function voters(): int
    {
        $cutoff = $this->today->subYearsNoOverflow(17)->toDateString();

        return $this->active()->where(fn (Builder $q) => $q
            ->whereDate('p.birth_date', '<=', $cutoff)
            ->orWhereIn('p.marital_status', ['married_registered', 'married_unregistered']))->count();
    }
}
