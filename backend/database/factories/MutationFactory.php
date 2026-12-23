<?php

namespace Database\Factories;

use App\Enums\MutationType;
use App\Models\Mutation;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Mutation> */
class MutationFactory extends Factory
{
    protected $model = Mutation::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'type' => MutationType::MoveIn,
            'resident_id' => Resident::factory(),
            'occurred_on' => fake()->dateTimeBetween('-2 years', 'now'),
            'recorded_by' => User::factory(),
        ];
    }
}
