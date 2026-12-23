<?php

namespace App\Support\Ledger;

use App\Enums\ResidentStatus;

/** Where a resident stands after a sequence of mutations. `status` is null before the first one. */
final readonly class ResidentState
{
    public function __construct(
        public ?ResidentStatus $status = null,
        public ?string $householdUnitId = null,
    ) {}

    public function describe(): string
    {
        return $this->status?->label() ?? 'belum tercatat sebagai warga';
    }
}
