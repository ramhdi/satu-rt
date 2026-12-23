<?php

namespace App\Actions\FamilyCards;

use App\Enums\FamilyRelationship;
use App\Models\FamilyCard;
use App\Models\FamilyCardMember;
use App\Models\Person;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Puts a person on a Kartu Keluarga. A person is a current member of one card at a time, and a card
 * has one current head (spec §6.2). To move someone to another card use MoveMemberToCard.
 */
final class AddFamilyCardMember
{
    /**
     * @param  array<string, mixed>  $data  relationship, sequence, joined_on
     */
    public function execute(FamilyCard $card, Person $person, array $data = []): FamilyCardMember
    {
        $valid = Validator::make($data, [
            'relationship' => ['nullable', Rule::enum(FamilyRelationship::class)],
            'sequence' => ['nullable', 'integer', 'between:1,99'],
            'joined_on' => ['nullable', 'date_format:Y-m-d'],
        ])->validate();

        return DB::transaction(function () use ($card, $person, $valid): FamilyCardMember {
            $card = FamilyCard::query()->whereKey($card->getKey())->lockForUpdate()->firstOrFail();
            $person = Person::query()->whereKey($person->getKey())->lockForUpdate()->firstOrFail();

            $current = FamilyCardMember::query()->where('person_id', $person->getKey())->whereNull('left_on')->with('familyCard')->first();
            if ($current !== null) {
                $where = $current->family_card_id === $card->getKey() ? 'Kartu Keluarga ini' : 'Kartu Keluarga atas nama '.($current->familyCard->head_name ?? 'lain');

                throw ValidationException::withMessages(['person_id' => "{$person->full_name} sudah tercatat di {$where}. Akhiri keanggotaan itu dulu atau pindahkan."]);
            }

            if (($valid['relationship'] ?? null) === FamilyRelationship::Head->value) {
                MembershipRules::assertNoOtherHead($card, null);
            }

            $member = FamilyCardMember::query()->create([...$valid, 'family_card_id' => $card->getKey(), 'person_id' => $person->getKey()]);
            MembershipRules::syncHead($card);

            return $member;
        });
    }
}
