<?php

namespace App\Http\Resources;

use App\Models\HouseholdUnit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin HouseholdUnit */
class HouseholdUnitResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'address' => $this->address,
            'label' => $this->label,
            'display_name' => $this->label ?? $this->address,
            'owner_name' => $this->owner_name,
            'owner_phone' => $this->owner_phone,
            'latitude' => $this->latitude === null ? null : (float) $this->latitude,
            'longitude' => $this->longitude === null ? null : (float) $this->longitude,
            'notes' => $this->notes,
            'active_residents_count' => $this->whenCounted('residents'),
            'version' => $this->version,
        ];
    }
}
