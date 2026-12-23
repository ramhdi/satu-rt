<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * Mirrors a government code table: validated in PHP only, no database CHECK constraint (spec §6.1).
 */
enum Nationality: string
{
    use HasValues;

    case Wni = 'wni';
    case Wna = 'wna';
}
