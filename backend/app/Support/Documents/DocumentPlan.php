<?php

namespace App\Support\Documents;

use App\Enums\DocumentType;
use App\Models\FamilyCard;
use App\Support\Warning;

/**
 * What applying a document would do, computed without writing anything. The review screen shows it;
 * ApplyDocument executes it with the user's choices.
 */
final readonly class DocumentPlan
{
    /**
     * @param  list<SubjectPlan>  $subjects
     * @param  list<array{person_id: string, full_name: string, relationship: ?string, is_resident: bool}>  $missing  current members of the card that this (full, not older) KK no longer lists
     * @param  list<Warning>  $warnings
     * @param  array<string, mixed>  $payload  the validated input
     */
    public function __construct(
        public DocumentType $type,
        public ?string $issuedOn,
        public string $receivedOn,
        public array $subjects,
        public ?CardPlan $card,
        public array $missing,
        public array $warnings,
        public array $payload,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'document_type' => $this->type->value,
            'issued_on' => $this->issuedOn,
            'received_on' => $this->receivedOn,
            'card' => $this->card?->toArray(),
            'subjects' => array_map(fn (SubjectPlan $s): array => $s->toArray(), $this->subjects),
            'missing_members' => $this->missing,
            'warnings' => array_map(fn (Warning $w): array => $w->toArray(), $this->warnings),
        ];
    }

    public function cardModel(): ?FamilyCard
    {
        return $this->card?->card;
    }
}
