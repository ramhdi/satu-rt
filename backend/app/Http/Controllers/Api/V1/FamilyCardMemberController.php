<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\FamilyCards\EndFamilyCardMembership;
use App\Actions\FamilyCards\MoveMemberToCard;
use App\Actions\FamilyCards\UpdateFamilyCardMember;
use App\Enums\LeaveReason;
use App\Http\Controllers\Controller;
use App\Http\Resources\FamilyCardMemberResource;
use App\Models\FamilyCard;
use App\Models\FamilyCardMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A person's membership of a Kartu Keluarga (spec §6.2).
 *
 * @tags Family cards
 */
class FamilyCardMemberController extends Controller
{
    /** Change the relationship, printed order or join date of a membership */
    public function update(Request $request, FamilyCardMember $familyCardMember, UpdateFamilyCardMember $update): FamilyCardMemberResource
    {
        Gate::authorize('update', $familyCardMember);

        return new FamilyCardMemberResource($update->execute($familyCardMember, $request->all())->load('person'));
    }

    /**
     * End a membership
     *
     * Death, marriage, divorce, moving, split or correction. Does not record the matching
     * population mutation: record it separately.
     */
    public function end(Request $request, FamilyCardMember $familyCardMember, EndFamilyCardMembership $end): FamilyCardMemberResource
    {
        Gate::authorize('update', $familyCardMember);

        return new FamilyCardMemberResource($end->execute($familyCardMember, $request->string('left_on')->toString(), $request->string('leave_reason')->toString())->load('person'));
    }

    /**
     * Move to another card
     *
     * Ends this membership and starts one on `family_card_id` on `date` (marriage, split). Returns the new membership.
     */
    public function move(Request $request, FamilyCardMember $familyCardMember, MoveMemberToCard $move): JsonResponse
    {
        Gate::authorize('update', $familyCardMember);

        if ($familyCardMember->left_on !== null) {
            throw ValidationException::withMessages(['member' => 'Keanggotaan ini sudah berakhir; pindahkan keanggotaan yang masih berjalan.']);
        }

        $data = $request->validate([
            'family_card_id' => ['required', 'uuid', Rule::exists('family_cards', 'id')->whereNull('deleted_at')],
            'date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', Rule::enum(LeaveReason::class)],
        ]);

        $person = $familyCardMember->person()->firstOrFail();
        $card = FamilyCard::query()->whereKey($data['family_card_id'])->firstOrFail();
        $new = $move->execute($person, $card, $data['date'], LeaveReason::from($data['reason']), $request->only(['relationship', 'sequence']));

        return (new FamilyCardMemberResource($new->load('person')))->response()->setStatusCode(201);
    }
}
