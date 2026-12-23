<?php

namespace App\Support\Ledger;

use App\Models\Mutation;
use DomainException;

/** A mutation that cannot happen given what came before it in the resident's history. */
final class LedgerViolation extends DomainException
{
    public function __construct(public readonly Mutation $mutation, public readonly ResidentState $before)
    {
        $type = $mutation->type;

        parent::__construct(sprintf(
            '%s tidak dapat dicatat pada %s: status warga saat itu %s.',
            $type->label(),
            $mutation->occurred_on->format('Y-m-d'),
            $before->describe(),
        ));
    }
}
