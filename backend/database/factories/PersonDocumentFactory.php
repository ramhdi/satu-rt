<?php

namespace Database\Factories;

use App\Enums\DocumentType;
use App\Models\Person;
use App\Models\PersonDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PersonDocument> */
class PersonDocumentFactory extends Factory
{
    protected $model = PersonDocument::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'person_id' => Person::factory(),
            'document_type' => DocumentType::Ktp,
            'issued_on' => fake()->dateTimeBetween('-5 years', '-1 month'),
            'received_on' => now(),
            'recorded_by' => User::factory(),
        ];
    }
}
