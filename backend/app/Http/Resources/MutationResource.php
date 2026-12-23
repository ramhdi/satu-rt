<?php

namespace App\Http\Resources;

use App\Models\Mutation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Mutation */
class MutationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'resident_id' => $this->resident_id,
            'occurred_on' => $this->occurred_on->toDateString(),
            'from_household_unit_id' => $this->from_household_unit_id,
            'to_household_unit_id' => $this->to_household_unit_id,
            'external_address' => $this->external_address,
            'notes' => $this->notes,
            'recorded_by' => $this->recorded_by,
            'voided_at' => $this->voided_at?->toIso8601String(),
            'voided_by' => $this->voided_by,
            'void_reason' => $this->void_reason,
            'resident' => new ResidentResource($this->whenLoaded('resident')),
            'version' => $this->version,
        ];
    }
}
