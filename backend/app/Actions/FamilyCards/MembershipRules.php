<?php

namespace App\Actions\FamilyCards;

use App\Enums\FamilyRelationship;
use App\Models\FamilyCard;
use App\Models\FamilyCardMember;
use Illuminate\Validation\ValidationException;

/** Rules shared by the membership Actions. Call inside a transaction with the card locked. */
final class MembershipRules
{
    /** A card has at most one current head (the database enforces it too). */
    public static function assertNoOtherHead(FamilyCard $card, ?FamilyCardMember $except): void
    {
        $head = FamilyCardMember::query()
            ->where('family_card_id', $card->getKey())
            ->where('relationship', FamilyRelationship::Head->value)
            ->whereNull('left_on')
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except?->getKey()))
            ->with('person')
            ->first();

        if ($head !== null) {
            throw ValidationException::withMessages(['relationship' => 'Kartu Keluarga ini sudah punya kepala keluarga: '.($head->person->full_name ?? '-').'.']);
        }
    }

    /** `head_person_id` follows whoever is the current head member; null when the head has left. */
    public static function syncHead(FamilyCard $card): void
    {
        $head = FamilyCardMember::query()
            ->where('family_card_id', $card->getKey())
            ->where('relationship', FamilyRelationship::Head->value)
            ->whereNull('left_on')
            ->first();

        $card->forceFill(['head_person_id' => $head?->person_id])->save();
    }
}
