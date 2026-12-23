<?php

namespace Database\Factories;

use App\Enums\FamilyRelationship;
use App\Models\FamilyCard;
use App\Models\FamilyCardMember;
use App\Models\Person;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FamilyCardMember> */
class FamilyCardMemberFactory extends Factory
{
    protected $model = FamilyCardMember::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'family_card_id' => FamilyCard::factory(),
            'person_id' => Person::factory(),
            'relationship' => FamilyRelationship::Child,
        ];
    }

    public function left(string $on, string $reason): static
    {
        return $this->state(['left_on' => $on, 'leave_reason' => $reason]);
    }
}
