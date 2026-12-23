<?php

namespace App\Actions\FamilyCards;

use App\Models\FamilyCard;
use App\Models\PersonDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Tombstones a card entered by mistake, with its memberships. Refused once a KK document was recorded against it. */
final class DeleteFamilyCard
{
    public function execute(FamilyCard $card): void
    {
        DB::transaction(function () use ($card): void {
            $card = FamilyCard::query()->whereKey($card->getKey())->lockForUpdate()->firstOrFail();

            if (PersonDocument::query()->where('family_card_id', $card->getKey())->exists()) {
                throw ValidationException::withMessages(['family_card' => 'Kartu Keluarga ini sudah punya dokumen yang tercatat dan tidak bisa dihapus.']);
            }

            $card->members()->get()->each->delete();
            $card->delete();
        });
    }
}
