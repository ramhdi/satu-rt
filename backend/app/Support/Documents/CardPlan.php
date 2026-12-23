<?php

namespace App\Support\Documents;

use App\Models\FamilyCard;

/** The family card side of a KK or KIA. */
final readonly class CardPlan
{
    public const NEW = 'new';

    public const MATCHED = 'matched';

    /**
     * @param  array<string, mixed>  $fields  header fields on the document, including the number
     * @param  list<FieldChange>  $changes  differences from the stored header (KK only; a KIA never edits a header)
     * @param  list<string>  $confirmed
     * @param  array<string, string>  $choices
     */
    public function __construct(
        public string $status,
        public ?FamilyCard $card,
        public array $fields,
        public array $changes,
        public array $confirmed,
        public array $choices,
        public bool $older,
        public bool $partial,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'family_card_id' => $this->card?->getKey(),
            'is_partial' => $this->partial,
            'older_than_stored' => $this->older,
            'changes' => array_map(fn (FieldChange $c): array => $c->toArray(), $this->changes),
        ];
    }
}
