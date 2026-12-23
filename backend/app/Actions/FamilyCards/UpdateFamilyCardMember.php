<?php

namespace App\Actions\FamilyCards;

use App\Enums\FamilyRelationship;
use App\Models\FamilyCard;
use App\Models\FamilyCardMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Edits the role, printed order or join date of a membership. Leaving is EndFamilyCardMembership. */
final class UpdateFamilyCardMember
{
    /**
     * @param  array<string, mixed>  $data  any of relationship, sequence, joined_on
     */
    public function execute(FamilyCardMember $member, array $data): FamilyCardMember
    {
        $valid = Validator::make($data, [
            'relationship' => ['sometimes', 'nullable', Rule::enum(FamilyRelationship::class)],
            'sequence' => ['sometimes', 'nullable', 'integer', 'between:1,99'],
            'joined_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ])->validate();

        return DB::transaction(function () use ($member, $valid): FamilyCardMember {
            $card = FamilyCard::query()->whereKey($member->family_card_id)->lockForUpdate()->firstOrFail();
            $member = FamilyCardMember::query()->whereKey($member->getKey())->firstOrFail();

            if ($member->left_on !== null && array_key_exists('relationship', $valid)) {
                throw ValidationException::withMessages(['relationship' => 'Keanggotaan ini sudah berakhir; perannya tidak bisa diubah.']);
            }

            if (($valid['relationship'] ?? null) === FamilyRelationship::Head->value) {
                MembershipRules::assertNoOtherHead($card, $member);
            }

            $joinedOn = array_key_exists('joined_on', $valid) ? $valid['joined_on'] : $member->joined_on?->toDateString();
            if ($joinedOn !== null && $member->left_on !== null && $member->left_on->toDateString() < $joinedOn) {
                throw ValidationException::withMessages(['joined_on' => 'Tanggal bergabung tidak boleh setelah tanggal keluar.']);
            }

            $member->fill($valid)->save();
            MembershipRules::syncHead($card);

            return $member;
        });
    }
}
