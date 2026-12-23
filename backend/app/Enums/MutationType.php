<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * RT-internal value list: also enforced by a database CHECK constraint (spec §6.1).
 */
enum MutationType: string
{
    use HasValues;

    case Initial = 'initial';
    case Birth = 'birth';
    case Death = 'death';
    case MoveIn = 'move_in';
    case MoveOut = 'move_out';
    case MoveWithin = 'move_within';
}
