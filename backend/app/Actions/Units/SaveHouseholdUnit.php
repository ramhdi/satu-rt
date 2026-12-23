<?php

namespace App\Actions\Units;

use App\Actions\Support\SaveResult;
use App\Models\HouseholdUnit;
use App\Support\Warning;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Creates or edits a dwelling. Addresses are irregular and not unique, so a duplicate address +
 * label only warns (spec §6.3).
 */
final class SaveHouseholdUnit
{
    /**
     * @param  array<string, mixed>  $data  address, label, owner_name, owner_phone, latitude, longitude, notes
     * @return SaveResult<HouseholdUnit>
     */
    public function execute(array $data, ?HouseholdUnit $unit = null): SaveResult
    {
        $required = $unit === null ? 'required' : 'sometimes';

        $valid = Validator::make($data, [
            'address' => [$required, 'string', 'max:255'],
            'label' => ['sometimes', 'nullable', 'string', 'max:100'],
            'owner_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'owner_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ])->validate();

        $unit ??= new HouseholdUnit;
        $unit->fill($valid);

        // Coordinates come as a pair (database CHECK): give a friendly message first.
        if (($unit->latitude === null) !== ($unit->longitude === null)) {
            throw ValidationException::withMessages(['latitude' => 'Lintang dan bujur harus diisi bersamaan.']);
        }

        return DB::transaction(function () use ($unit): SaveResult {
            $unit->save();

            $twins = HouseholdUnit::query()
                ->whereKeyNot($unit->getKey())
                ->whereRaw('lower(address) = ?', [mb_strtolower($unit->address)])
                ->whereRaw("lower(coalesce(label, '')) = ?", [mb_strtolower($unit->label ?? '')])
                ->pluck('id')->all();

            $warnings = $twins === [] ? [] : [new Warning('duplicate_unit', 'Sudah ada rumah dengan alamat dan label yang sama.', ['unit_ids' => $twins])];

            return new SaveResult($unit, $warnings);
        });
    }
}
