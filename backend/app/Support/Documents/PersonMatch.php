<?php

namespace App\Support\Documents;

use App\Models\Person;

/**
 * Result of looking for the person a document belongs to. `ambiguous` means the caller must choose
 * (an explicit person, or a new one); `candidates` are then the people to pick from.
 */
final readonly class PersonMatch
{
    public const MATCHED = 'matched';

    public const NEW = 'new';

    public const AMBIGUOUS = 'ambiguous';

    /** @param list<Person> $candidates */
    public function __construct(
        public string $status,
        public ?Person $person = null,
        public ?string $by = null,
        public array $candidates = [],
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'person_id' => $this->person?->getKey(),
            'by' => $this->by,
            'candidates' => array_map(fn (Person $p): array => [
                'person_id' => $p->getKey(),
                'full_name' => $p->full_name,
                'birth_date' => $p->birth_date?->toDateString(),
                'has_nik' => $p->nik !== null,
                'mother_name' => $p->mother_name,
            ], $this->candidates),
        ];
    }
}
