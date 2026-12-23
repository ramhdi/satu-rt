<?php

namespace App\Http\Resources;

use App\Models\Person;
use App\Models\PersonDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Person */
class PersonResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $fields = [];
        foreach (Person::DOCUMENT_FIELDS as $field) {
            $value = $this->resource->getAttribute($field);
            $fields[$field] = $value instanceof \BackedEnum ? $value->value : ($value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value);
        }

        return [
            'id' => $this->id,
            ...$fields,
            'field_sources' => $this->field_sources ?? [],
            'resident' => new ResidentResource($this->whenLoaded('resident')),
            'current_membership' => new FamilyCardMemberResource($this->whenLoaded('currentMembership')),
            'documents' => $this->whenLoaded('documents', fn () => $this->documents->map(fn (PersonDocument $d): array => [
                'id' => $d->id,
                'document_type' => $d->document_type->value,
                'family_card_id' => $d->family_card_id,
                'issued_on' => $d->issued_on?->toDateString(),
                'received_on' => $d->received_on->toDateString(),
            ])->all()),
            'version' => $this->version,
        ];
    }
}
