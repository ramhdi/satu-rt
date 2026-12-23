<?php

namespace App\Http\Resources;

use App\Models\FamilyCard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin FamilyCard */
class FamilyCardResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'family_card_number' => $this->family_card_number,
            'head_name' => $this->head_name,
            'head_person_id' => $this->head_person_id,
            'address' => $this->address,
            'rt' => $this->rt,
            'rw' => $this->rw,
            'village' => $this->village,
            'district' => $this->district,
            'city' => $this->city,
            'province' => $this->province,
            'postal_code' => $this->postal_code,
            'issued_on' => $this->issued_on?->toDateString(),
            'is_partial' => $this->is_partial,
            'members' => FamilyCardMemberResource::collection($this->whenLoaded('members')),
            'version' => $this->version,
        ];
    }
}
