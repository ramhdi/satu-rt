<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * Mirrors a government code table: validated in PHP only, no database CHECK constraint (spec §6.1).
 */
enum BloodType: string
{
    use HasValues;

    case A = 'a';
    case B = 'b';
    case Ab = 'ab';
    case O = 'o';
    case Unknown = 'unknown';
}
