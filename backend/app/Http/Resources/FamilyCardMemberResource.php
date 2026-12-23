<?php

namespace App\Http\Resources;

use App\Models\FamilyCardMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin FamilyCardMember */
class FamilyCardMemberResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'family_card_id' => $this->family_card_id,
            'person_id' => $this->person_id,
            'relationship' => $this->relationship?->value,
            'sequence' => $this->sequence,
            'joined_on' => $this->joined_on?->toDateString(),
            'left_on' => $this->left_on?->toDateString(),
            'leave_reason' => $this->leave_reason?->value,
            'person' => new PersonResource($this->whenLoaded('person')),
            'version' => $this->version,
        ];
    }
}
