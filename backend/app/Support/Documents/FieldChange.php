<?php

namespace App\Support\Documents;

/**
 * One field where a document disagrees with what is stored (spec §6.4). `old` null means the field
 * was empty, so it is simply filled in and needs no decision. `default` is `new`, `keep` or null
 * (no default: the user must choose).
 */
final readonly class FieldChange
{
    public const NEW = 'new';

    public const KEEP = 'keep';

    public function __construct(
        public string $field,
        public ?string $old,
        public string $new,
        public ?string $default,
        public ?string $sourceDoc,
        public ?string $sourceIssuedOn,
    ) {}

    /** True when this replaces a stored value (not just filling a gap). */
    public function isConflict(): bool
    {
        return $this->old !== null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'field' => $this->field,
            'label' => FieldLabels::of($this->field),
            'old' => $this->old,
            'new' => $this->new,
            'default' => $this->default,
            'conflict' => $this->isConflict(),
            'old_source' => $this->sourceDoc === null ? null : ['doc' => $this->sourceDoc, 'issued_on' => $this->sourceIssuedOn],
        ];
    }
}
