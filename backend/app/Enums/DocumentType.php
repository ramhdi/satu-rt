<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * RT-internal value list: also enforced by a database CHECK constraint (spec §6.1).
 */
enum DocumentType: string
{
    use HasValues;

    case Ktp = 'ktp';
    case Kk = 'kk';
    case Kia = 'kia';
}
