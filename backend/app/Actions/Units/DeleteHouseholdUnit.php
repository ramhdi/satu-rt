<?php

namespace App\Actions\Units;

use App\Enums\ResidentStatus;
use App\Models\HouseholdUnit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Tombstones a dwelling entered by mistake. Not possible while someone lives there. */
final class DeleteHouseholdUnit
{
    public function execute(HouseholdUnit $unit): void
    {
        DB::transaction(function () use ($unit): void {
            $unit = HouseholdUnit::query()->whereKey($unit->getKey())->lockForUpdate()->firstOrFail();

            if ($unit->residents()->where('status', ResidentStatus::Active->value)->exists()) {
                throw ValidationException::withMessages(['unit' => 'Rumah ini masih berpenghuni. Pindahkan penghuninya terlebih dahulu.']);
            }

            $unit->delete();
        });
    }
}
