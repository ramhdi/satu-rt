<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * Mirrors a government code table: validated in PHP only, no database CHECK constraint (spec §6.1).
 */
enum Education: string
{
    use HasValues;

    case None = 'none';
    case EarlyChildhood = 'early_childhood';
    case PrimaryIncomplete = 'primary_incomplete';
    case Primary = 'primary';
    case JuniorHigh = 'junior_high';
    case SeniorHigh = 'senior_high';
    case Diploma12 = 'diploma_1_2';
    case Diploma3 = 'diploma_3';
    case Diploma4Bachelor = 'diploma_4_bachelor';
    case Master = 'master';
    case Doctorate = 'doctorate';
    case Other = 'other';
}
