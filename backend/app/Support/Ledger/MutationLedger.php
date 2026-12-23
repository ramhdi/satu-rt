<?php

namespace App\Support\Ledger;

use App\Enums\MutationType;
use App\Enums\ResidentStatus;
use App\Models\Mutation;

/**
 * The state machine behind `residents.status` and `residents.household_unit_id` (spec §6.3).
 * Pure: it only looks at the mutations it is given, never at the database.
 *
 *   (nothing) --initial | birth | move_in--> active
 *   active    --move_within--> active (new unit)
 *   active    --move_out--> moved_out
 *   active    --death--> deceased
 *   moved_out --move_in--> active
 *   deceased  --(nothing)
 *
 * Callers pass the NON-voided mutations of one resident, in any order. Replaying the whole
 * history (instead of looking only at the latest state) is what keeps backdated entries and
 * voids honest: an entry that would make a later one impossible is refused.
 */
final class MutationLedger
{
    /** @return list<MutationType> */
    public static function allowedFrom(?ResidentStatus $status): array
    {
        return match ($status) {
            null => [MutationType::Initial, MutationType::Birth, MutationType::MoveIn],
            ResidentStatus::Active => [MutationType::MoveWithin, MutationType::MoveOut, MutationType::Death],
            ResidentStatus::MovedOut => [MutationType::MoveIn],
            ResidentStatus::Deceased => [],
        };
    }

    public static function apply(ResidentState $state, Mutation $mutation): ResidentState
    {
        if (! in_array($mutation->type, self::allowedFrom($state->status), true)) {
            throw new LedgerViolation($mutation, $state);
        }

        return match ($mutation->type) {
            MutationType::Initial, MutationType::Birth, MutationType::MoveIn => new ResidentState(ResidentStatus::Active, $mutation->to_household_unit_id),
            MutationType::MoveWithin => new ResidentState(ResidentStatus::Active, $mutation->to_household_unit_id),
            MutationType::MoveOut => new ResidentState(ResidentStatus::MovedOut, null),
            MutationType::Death => new ResidentState(ResidentStatus::Deceased, null),
        };
    }

    /**
     * Replay the history. Returns the final state, and for each mutation (by object id) the
     * state just before it, which is where `from_household_unit_id` comes from.
     *
     * Order: by date, then by arrival at the server (`sync_revision`; mutations are never edited
     * except when voided, so revision order is insertion order). An unsaved mutation has no
     * revision yet and sorts after saved ones of the same date.
     *
     * @param  iterable<Mutation>  $mutations
     * @return array{state: ResidentState, before: array<int, ResidentState>}
     *
     * @throws LedgerViolation
     */
    public static function replay(iterable $mutations): array
    {
        $state = new ResidentState;
        $before = [];

        foreach (self::sorted($mutations) as $mutation) {
            $before[spl_object_id($mutation)] = $state;
            $state = self::apply($state, $mutation);
        }

        return ['state' => $state, 'before' => $before];
    }

    /**
     * @param  iterable<Mutation>  $mutations
     * @return list<Mutation>
     */
    public static function sorted(iterable $mutations): array
    {
        $list = [...$mutations];

        usort($list, static fn (Mutation $a, Mutation $b): int => [$a->occurred_on->format('Y-m-d'), self::revision($a)]
            <=> [$b->occurred_on->format('Y-m-d'), self::revision($b)]);

        return $list;
    }

    private static function revision(Mutation $mutation): int
    {
        $revision = (int) $mutation->getAttribute('sync_revision'); // set by SyncSchema's trigger, invisible to static analysis

        return $revision > 0 ? $revision : PHP_INT_MAX;
    }
}
