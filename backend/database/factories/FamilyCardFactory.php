<?php

namespace Database\Factories;

use App\Models\FamilyCard;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FamilyCard> */
class FamilyCardFactory extends Factory
{
    protected $model = FamilyCard::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $faker = fake('id_ID');

        return [
            // Province code 99 does not exist: fake numbers never match a real card.
            'family_card_number' => '99'.$faker->unique()->numerify('##############'),
            'head_name' => strtoupper($faker->name()),
            'address' => $faker->streetAddress(),
            'rt' => '003',
            'rw' => '005',
            'is_partial' => false,
        ];
    }

    public function partial(): static
    {
        return $this->state(['is_partial' => true]);
    }
}
