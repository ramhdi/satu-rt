<?php

namespace App\Support\Documents;

use App\Models\FamilyCardMember;
use App\Support\Warning;

/** One person on a document: the holder of a KTP or KIA, or one row of a KK. */
final readonly class SubjectPlan
{
    public const ADD = 'add';

    public const UPDATE = 'update';

    public const MOVE = 'move';

    public const NONE = 'none';

    /**
     * @param  string  $key  where this subject sits in the payload (`person` or `members.3`), used in error keys
     * @param  array<string, mixed>  $input  the validated subject from the payload
     * @param  array<string, mixed>  $fields  its document fields, blanks removed
     * @param  list<FieldChange>  $changes
     * @param  list<string>  $confirmed  equal fields whose source date moves forward
     * @param  list<Warning>  $warnings
     * @param  ?FamilyCardMember  $current  the person's open membership, if any
     */
    public function __construct(
        public string $key,
        public array $input,
        public PersonMatch $match,
        public array $fields,
        public array $changes,
        public array $confirmed,
        public string $membership,
        public ?FamilyCardMember $current,
        public bool $isResident,
        public ?string $suggestedLegalAddress,
        public array $warnings,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'match' => $this->match->toArray(),
            'changes' => array_map(fn (FieldChange $c): array => $c->toArray(), $this->changes),
            'membership' => $this->membership,
            'current_family_card_id' => $this->current?->family_card_id,
            'is_resident' => $this->isResident,
            'suggested_legal_address' => $this->suggestedLegalAddress,
            'warnings' => array_map(fn (Warning $w): array => $w->toArray(), $this->warnings),
        ];
    }
}
