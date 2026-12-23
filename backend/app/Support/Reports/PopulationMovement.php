<?php

namespace App\Support\Reports;

use App\Enums\MutationType;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Data for the monthly mutation report R2 (spec §9), computed from the mutation ledger only.
 *
 *   opening + births + moved_in - deaths - moved_out = ending
 *
 * `initial` entries are the opening population: they are counted in the opening line of the month
 * they fall in (or any later month) and never as movements. Voided mutations and deleted
 * records are ignored. Dates are local calendar dates (Asia/Jakarta, spec §6.1).
 *
 * Columns: `all` residents, and `in_rt` / `elsewhere` (legal address) reported separately.
 */
final class PopulationMovement
{
    public const LINES = ['opening', 'births', 'moved_in', 'deaths', 'moved_out', 'ending'];

    /**
     * @return array{month: string, from: string, to: string, all: array<string, array<string, int>>, in_rt: array<string, array<string, int>>, elsewhere: array<string, array<string, int>>}
     */
    public function forMonth(CarbonInterface $anyDayInMonth): array
    {
        $day = CarbonImmutable::parse($anyDayInMonth->toDateString());
        $from = $day->startOfMonth()->toDateString();
        $to = $day->endOfMonth()->toDateString();

        $rows = DB::table('mutations as m')
            ->join('residents as r', 'r.id', '=', 'm.resident_id')
            ->join('persons as p', 'p.id', '=', 'r.person_id')
            ->whereNull('m.voided_at')
            ->whereNull('m.deleted_at')
            ->whereNull('r.deleted_at')
            ->whereNull('p.deleted_at')
            ->where('m.occurred_on', '<=', $to)
            ->selectRaw('m.type, p.sex, r.legal_address, (m.occurred_on < ?) as before_month, count(*) as n', [$from])
            ->groupByRaw('1, 2, 3, 4') // by position: the bound date appears only once in the query
            ->get();

        /** @var array<string, array<string, array<string, int>>> $groups group => line => column => count */
        $groups = [];
        foreach (['all', 'in_rt', 'elsewhere'] as $group) {
            foreach (self::LINES as $line) {
                $groups[$group][$line] = ['male' => 0, 'female' => 0, 'total' => 0];
            }
        }

        foreach ($rows as $row) {
            $type = MutationType::from($row->type);
            $sex = $row->sex === 'female' ? 'female' : 'male';
            $n = (int) $row->n;
            $before = (bool) $row->before_month;

            $line = match (true) {
                $type === MutationType::Initial => 'opening',
                $before => 'opening',
                default => match ($type) {
                    MutationType::Birth => 'births',
                    MutationType::MoveIn => 'moved_in',
                    MutationType::Death => 'deaths',
                    MutationType::MoveOut => 'moved_out',
                    default => null,
                },
            };

            if ($line === null) {
                continue; // move_within: no change in population
            }

            // Before the month, an arrival or departure only moves the opening balance.
            $signed = $line === 'opening' ? $type->populationDelta() * $n : $n;

            foreach (['all', $row->legal_address === 'in_rt' ? 'in_rt' : 'elsewhere'] as $group) {
                $groups[$group][$line][$sex] += $signed;
                $groups[$group][$line]['total'] += $signed;
            }
        }

        foreach ($groups as $group => $lines) {
            foreach (['male', 'female', 'total'] as $column) {
                $groups[$group]['ending'][$column] = $lines['opening'][$column] + $lines['births'][$column] + $lines['moved_in'][$column]
                    - $lines['deaths'][$column] - $lines['moved_out'][$column];
            }
        }

        return ['month' => $day->format('Y-m'), 'from' => $from, 'to' => $to, 'all' => $groups['all'], 'in_rt' => $groups['in_rt'], 'elsewhere' => $groups['elsewhere']];
    }
}
