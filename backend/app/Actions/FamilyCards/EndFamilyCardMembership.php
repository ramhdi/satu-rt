<?php

namespace App\Actions\FamilyCards;

use App\Enums\LeaveReason;
use App\Models\FamilyCard;
use App\Models\FamilyCardMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Closes a membership: death, marriage, divorce, moving away or a correction (spec §6.2). Does not
 * record the matching population mutation (a death, a move-out): that is a separate, deliberate
 * entry, which the KK scan flow will prompt for.
 */
final class EndFamilyCardMembership
{
    public function execute(FamilyCardMember $member, string $leftOn, string $reason): FamilyCardMember
    {
        $valid = Validator::make(['left_on' => $leftOn, 'leave_reason' => $reason], [
            'left_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'leave_reason' => ['required', Rule::enum(LeaveReason::class)],
        ], ['left_on.before_or_equal' => 'Tanggal keluar tidak boleh di masa depan.'])->validate();

        return DB::transaction(function () use ($member, $valid): FamilyCardMember {
            $card = FamilyCard::query()->whereKey($member->family_card_id)->lockForUpdate()->firstOrFail();
            $member = FamilyCardMember::query()->whereKey($member->getKey())->firstOrFail();

            if ($member->left_on !== null) {
                throw ValidationException::withMessages(['member' => 'Keanggotaan ini sudah berakhir.']);
            }

            if ($member->joined_on !== null && $valid['left_on'] < $member->joined_on->toDateString()) {
                throw ValidationException::withMessages(['left_on' => 'Tanggal keluar tidak boleh sebelum tanggal bergabung.']);
            }

            $member->fill($valid)->save();
            MembershipRules::syncHead($card);

            return $member;
        });
    }
}
