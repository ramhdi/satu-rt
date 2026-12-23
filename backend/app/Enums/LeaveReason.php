<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * RT-internal value list: also enforced by a database CHECK constraint (spec §6.1).
 */
enum LeaveReason: string
{
    use HasValues;

    case Death = 'death';
    case Marriage = 'marriage';
    case Divorce = 'divorce';
    case Moved = 'moved';
    case Split = 'split';
    case Correction = 'correction';
    case Other = 'other';
}
