<?php

namespace App\Actions\Residents;

use App\Actions\Mutations\RecordMutation;
use App\Enums\LegalAddress;
use App\Enums\LivingArrangement;
use App\Enums\MutationType;
use App\Enums\StayReason;
use App\Models\Person;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Makes a person a resident of this RT: creates the resident row together with its first mutation
 * (`initial`, `birth` or `move_in`), in one transaction (spec §6.3). A person who moved out and
 * comes back already has a resident row: record a `move_in` on it instead.
 */
final class RegisterResident
{
    /**
     * @param  array<string, mixed>  $resident  legal_address, living_arrangement, stay_reason, expected_until, lives_here, phone, notes
     * @param  array<string, mixed>  $firstMutation  see RecordMutation; type must be initial, birth or move_in
     */
    public function execute(Person $person, array $resident, array $firstMutation, User $actor): Resident
    {
        $valid = Validator::make($resident, [
            'legal_address' => ['required', Rule::enum(LegalAddress::class)],
            'living_arrangement' => ['required', Rule::enum(LivingArrangement::class)],
            'stay_reason' => ['nullable', Rule::enum(StayReason::class)],
            'expected_until' => ['nullable', 'date_format:Y-m-d'],
            'lives_here' => ['nullable', 'boolean'],
            'phone' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        $livesHere = (bool) ($valid['lives_here'] ?? true);

        if ($valid['legal_address'] === LegalAddress::Elsewhere->value && ! $livesHere) {
            throw ValidationException::withMessages(['lives_here' => 'Warga dengan alamat KTP di luar RT pasti tinggal di sini.']);
        }

        $firstType = MutationType::tryFrom((string) ($firstMutation['type'] ?? ''));
        if (! in_array($firstType, [MutationType::Initial, MutationType::Birth, MutationType::MoveIn], true)) {
            throw ValidationException::withMessages(['type' => 'Mutasi pertama harus data awal, kelahiran atau pindah masuk.']);
        }

        return DB::transaction(function () use ($person, $valid, $livesHere, $firstMutation, $actor): Resident {
            if (Resident::query()->where('person_id', $person->getKey())->exists()) {
                throw ValidationException::withMessages(['person_id' => 'Orang ini sudah terdaftar sebagai warga. Untuk warga yang kembali, catat pindah masuk.']);
            }

            $resident = Resident::query()->create([
                ...$valid,
                'person_id' => $person->getKey(),
                'lives_here' => $livesHere,
            ]);

            // Validates the first event and derives status and unit; any failure rolls everything back.
            (new RecordMutation)->execute($resident, $firstMutation, $actor);

            return $resident->refresh();
        });
    }
}
