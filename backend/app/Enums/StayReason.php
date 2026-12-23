<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * RT-internal value list: also enforced by a database CHECK constraint (spec §6.1).
 */
enum StayReason: string
{
    use HasValues;

    case Study = 'study';
    case Work = 'work';
    case Family = 'family';
    case Other = 'other';
}
