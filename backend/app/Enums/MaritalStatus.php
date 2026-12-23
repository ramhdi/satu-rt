<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * Mirrors a government code table: validated in PHP only, no database CHECK constraint (spec §6.1).
 */
enum MaritalStatus: string
{
    use HasValues;

    case Single = 'single';
    case MarriedRegistered = 'married_registered';
    case MarriedUnregistered = 'married_unregistered';
    case DivorcedRegistered = 'divorced_registered';
    case DivorcedUnregistered = 'divorced_unregistered';
    case Widowed = 'widowed';
}
