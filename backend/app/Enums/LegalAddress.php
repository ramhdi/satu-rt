<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * RT-internal value list: also enforced by a database CHECK constraint (spec §6.1).
 */
enum LegalAddress: string
{
    use HasValues;

    case InRt = 'in_rt';
    case Elsewhere = 'elsewhere';
}
