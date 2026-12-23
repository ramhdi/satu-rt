<?php

namespace App\Actions\FamilyCards;

use App\Enums\LeaveReason;
use App\Models\FamilyCard;
use App\Models\FamilyCardMember;
use App\Models\Person;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Marriage, a split household or a correction: ends the person's current membership and starts
 * one on another card on the same date, in one transaction.
 */
final class MoveMemberToCard
{
    /**
     * @param  array<string, mixed>  $newMembership  relationship, sequence
     */
    public function execute(Person $person, FamilyCard $to, string $date, LeaveReason $reason, array $newMembership = []): FamilyCardMember
    {
        return DB::transaction(function () use ($person, $to, $date, $reason, $newMembership): FamilyCardMember {
            $current = FamilyCardMember::query()->where('person_id', $person->getKey())->whereNull('left_on')->lockForUpdate()->first();

            if ($current === null) {
                throw ValidationException::withMessages(['person_id' => 'Orang ini tidak sedang tercatat di Kartu Keluarga mana pun.']);
            }

            if ($current->family_card_id === $to->getKey()) {
                throw ValidationException::withMessages(['family_card' => 'Orang ini sudah berada di Kartu Keluarga tujuan.']);
            }

            (new EndFamilyCardMembership)->execute($current, $date, $reason->value);

            return (new AddFamilyCardMember)->execute($to, $person, [...$newMembership, 'joined_on' => $date]);
        });
    }
}
