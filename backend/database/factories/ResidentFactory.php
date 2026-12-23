<?php

namespace Database\Factories;

use App\Enums\LegalAddress;
use App\Enums\LivingArrangement;
use App\Enums\ResidentStatus;
use App\Models\Person;
use App\Models\Resident;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Resident> */
class ResidentFactory extends Factory
{
    protected $model = Resident::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'person_id' => Person::factory(),
            'legal_address' => LegalAddress::InRt,
            'living_arrangement' => LivingArrangement::OwnHome,
            'lives_here' => true,
            'status' => ResidentStatus::Active,
        ];
    }

    /** KTP/KK address elsewhere; lives in the RT (student, worker, kos). */
    public function elsewhere(): static
    {
        return $this->state(['legal_address' => LegalAddress::Elsewhere, 'living_arrangement' => LivingArrangement::Boarding]);
    }

    /** Legal address in the RT but currently living elsewhere. */
    public function away(): static
    {
        return $this->state(['lives_here' => false]);
    }
}
