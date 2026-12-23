<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * Mirrors a government code table: validated in PHP only, no database CHECK constraint (spec §6.1).
 */
enum Religion: string
{
    use HasValues;

    case Islam = 'islam';
    case Protestant = 'protestant';
    case Catholic = 'catholic';
    case Hindu = 'hindu';
    case Buddhist = 'buddhist';
    case Confucian = 'confucian';
    case Other = 'other';
}
