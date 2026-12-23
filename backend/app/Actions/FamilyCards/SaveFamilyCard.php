<?php

namespace App\Actions\FamilyCards;

use App\Actions\Support\SaveResult;
use App\Exceptions\DuplicateRecordException;
use App\Models\FamilyCard;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Creates or edits the header of a Kartu Keluarga. A number that already belongs to another card
 * blocks the save and names that card (spec §6.5).
 */
final class SaveFamilyCard
{
    /**
     * @param  array<string, mixed>  $data  family_card_number, head_name, head_person_id, address, rt, rw, village, district, city, province, postal_code, issued_on, is_partial
     * @return SaveResult<FamilyCard>
     */
    public function execute(array $data, ?FamilyCard $card = null): SaveResult
    {
        $valid = Validator::make($data, FamilyCardRules::rules($card === null), FamilyCardRules::messages())->validate();

        $card ??= new FamilyCard;
        $card->fill($valid);

        $this->assertNumberIsFree($card);

        try {
            DB::transaction(fn () => $card->save());
        } catch (UniqueConstraintViolationException $e) {
            $this->assertNumberIsFree($card);

            throw $e;
        }

        return new SaveResult($card);
    }

    private function assertNumberIsFree(FamilyCard $card): void
    {
        if ($card->family_card_number === null) {
            return;
        }

        $other = FamilyCard::query()
            ->where('family_card_number', $card->family_card_number)
            ->when($card->exists, fn ($query) => $query->whereKeyNot($card->getKey()))
            ->first();

        if ($other !== null) {
            throw DuplicateRecordException::of('family_card_number', "Nomor KK sudah terdaftar atas nama kepala keluarga {$other->head_name}.", $other);
        }
    }
}
