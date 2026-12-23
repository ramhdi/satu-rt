<?php

namespace Database\Factories;

use App\Models\HouseholdUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<HouseholdUnit> */
class HouseholdUnitFactory extends Factory
{
    protected $model = HouseholdUnit::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $faker = fake('id_ID');

        return [
            'address' => $faker->streetAddress(),
            'label' => $faker->boolean(40) ? 'Rumah '.$faker->firstName() : null,
            'owner_name' => $faker->boolean(60) ? $faker->name() : null,
        ];
    }
}
