<?php

namespace App\Actions\Persons;

use App\Enums\BloodType;
use App\Enums\Education;
use App\Enums\MaritalStatus;
use App\Enums\Nationality;
use App\Enums\Religion;
use App\Enums\Sex;
use Illuminate\Validation\Rule;

/** Validation of the facts on a person; shared by SavePerson and the document review (spec §6.2). */
final class PersonRules
{
    /**
     * @param  bool  $create  full_name and sex are required when creating
     * @return array<string, list<mixed>>
     */
    public static function rules(bool $create): array
    {
        $required = $create ? 'required' : 'sometimes';
        $optional = ['sometimes', 'nullable'];

        return [
            'nik' => [...$optional, 'regex:/^[0-9]{16}$/'],
            'full_name' => [$required, 'string', 'max:150'],
            'birth_place' => [...$optional, 'string', 'max:100'],
            'birth_date' => [...$optional, 'date_format:Y-m-d', 'before_or_equal:today'],
            'sex' => [$required, Rule::enum(Sex::class)],
            'religion' => [...$optional, Rule::enum(Religion::class)],
            'belief_organization' => [...$optional, 'string', 'max:150'],
            'blood_type' => [...$optional, Rule::enum(BloodType::class)],
            'marital_status' => [...$optional, Rule::enum(MaritalStatus::class)],
            'marital_status_date' => [...$optional, 'date_format:Y-m-d'],
            'education' => [...$optional, Rule::enum(Education::class)],
            'occupation' => [...$optional, 'string', 'max:150'],
            'nationality' => ['sometimes', Rule::enum(Nationality::class)],
            'passport_number' => [...$optional, 'string', 'max:50'],
            'kitap_number' => [...$optional, 'string', 'max:50'],
            'birth_certificate_number' => [...$optional, 'string', 'max:50'],
            'father_name' => [...$optional, 'string', 'max:150'],
            'mother_name' => [...$optional, 'string', 'max:150'],
            'id_card_address' => [...$optional, 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'nik.regex' => 'NIK harus 16 digit angka.',
            'birth_date.before_or_equal' => 'Tanggal lahir tidak boleh di masa depan.',
        ];
    }
}
