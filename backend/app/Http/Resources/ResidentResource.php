<?php

namespace App\Http\Resources;

use App\Models\Resident;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Resident */
class ResidentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'person_id' => $this->person_id,
            'status' => $this->status->value,
            'household_unit_id' => $this->household_unit_id,
            'legal_address' => $this->legal_address->value,
            'living_arrangement' => $this->living_arrangement->value,
            'stay_reason' => $this->stay_reason?->value,
            'expected_until' => $this->expected_until?->toDateString(),
            'lives_here' => $this->lives_here,
            'phone' => $this->phone,
            'notes' => $this->notes,
            'person' => new PersonResource($this->whenLoaded('person')),
            'household_unit' => new HouseholdUnitResource($this->whenLoaded('householdUnit')),
            'version' => $this->version,
        ];
    }
}
