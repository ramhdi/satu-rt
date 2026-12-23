<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * RT-internal value list: also enforced by a database CHECK constraint (spec §6.1).
 */
enum UserRole: string
{
    use HasValues;

    case Superuser = 'superuser';
    case Head = 'head';
    case Secretary = 'secretary';
    case Treasurer = 'treasurer';
}
