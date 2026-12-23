<?php

namespace App\Actions\FamilyCards;

use Illuminate\Validation\Rule;

/** Validation of a family card header; shared by SaveFamilyCard and the document review. */
final class FamilyCardRules
{
    /**
     * Header columns a KK carries (the number identifies the card, the rest can differ between prints).
     *
     * @var list<string>
     */
    public const PRINTED_FIELDS = ['head_name', 'address', 'rt', 'rw', 'village', 'district', 'city', 'province', 'postal_code'];

    /**
     * @param  bool  $create  head_name and address are required when creating
     * @return array<string, list<mixed>>
     */
    public static function rules(bool $create): array
    {
        $required = $create ? 'required' : 'sometimes';
        $optional = ['sometimes', 'nullable'];

        return [
            'family_card_number' => [...$optional, 'regex:/^[0-9]{16}$/'],
            'head_name' => [$required, 'string', 'max:150'],
            'head_person_id' => [...$optional, 'uuid', Rule::exists('persons', 'id')->whereNull('deleted_at')],
            'address' => [$required, 'string', 'max:255'],
            'rt' => [...$optional, 'string', 'max:10'],
            'rw' => [...$optional, 'string', 'max:10'],
            'village' => [...$optional, 'string', 'max:100'],
            'district' => [...$optional, 'string', 'max:100'],
            'city' => [...$optional, 'string', 'max:100'],
            'province' => [...$optional, 'string', 'max:100'],
            'postal_code' => [...$optional, 'string', 'max:10'],
            'issued_on' => [...$optional, 'date_format:Y-m-d'],
            'is_partial' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return ['family_card_number.regex' => 'Nomor KK harus 16 digit angka.'];
    }
}
