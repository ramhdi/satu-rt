<?php

namespace App\Actions\Residents;

use App\Enums\LegalAddress;
use App\Enums\LivingArrangement;
use App\Enums\ResidentStatus;
use App\Enums\StayReason;
use App\Models\Resident;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Edits what the RT knows about a resident. `status` and the house are a projection of the
 * mutation ledger and are not editable here (use the mutation Actions); `person_id` never changes.
 */
final class UpdateResident
{
    /**
     * @param  array<string, mixed>  $data  any of legal_address, living_arrangement, stay_reason, expected_until, lives_here, phone, notes
     */
    public function execute(Resident $resident, array $data): Resident
    {
        $valid = Validator::make($data, [
            'legal_address' => ['sometimes', Rule::enum(LegalAddress::class)],
            'living_arrangement' => ['sometimes', Rule::enum(LivingArrangement::class)],
            'stay_reason' => ['sometimes', 'nullable', Rule::enum(StayReason::class)],
            'expected_until' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'lives_here' => ['sometimes', 'boolean'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ])->validate();

        return DB::transaction(function () use ($resident, $valid): Resident {
            $resident = Resident::query()->whereKey($resident->getKey())->lockForUpdate()->firstOrFail();
            $resident->fill($valid);

            if ($resident->legal_address === LegalAddress::Elsewhere && ! $resident->lives_here) {
                throw ValidationException::withMessages(['lives_here' => 'Warga dengan alamat KTP di luar RT pasti tinggal di sini.']);
            }

            // Back from being away: they need a house first (record a house move while away is allowed).
            if ($resident->isDirty('lives_here') && $resident->lives_here && $resident->status === ResidentStatus::Active && $resident->household_unit_id === null) {
                throw ValidationException::withMessages(['lives_here' => 'Catat pindah rumah terlebih dahulu agar warga ini punya rumah, lalu tandai tinggal di sini.']);
            }

            $resident->save();

            return $resident;
        });
    }
}
