<?php

namespace App\Actions\Residents;

use App\Models\Resident;
use App\Support\Ledger\ResidentState;
use RuntimeException;

/**
 * Writes the ledger-derived state onto the resident row. `status` and `household_unit_id` are
 * never edited by anything else (spec §6.3).
 */
final class ProjectResident
{
    public function execute(Resident $resident, ResidentState $state): Resident
    {
        if ($state->status === null) {
            throw new RuntimeException('A resident must keep at least one effective mutation.');
        }

        $resident->forceFill(['status' => $state->status, 'household_unit_id' => $state->householdUnitId])->save();

        return $resident;
    }
}
