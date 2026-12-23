<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * Mirrors a government code table: validated in PHP only, no database CHECK constraint (spec §6.1).
 */
enum FamilyRelationship: string
{
    use HasValues;

    case Head = 'head';
    case Husband = 'husband';
    case Wife = 'wife';
    case Child = 'child';
    case ChildInLaw = 'child_in_law';
    case Grandchild = 'grandchild';
    case Parent = 'parent';
    case ParentInLaw = 'parent_in_law';
    case Relative = 'relative';
    case Other = 'other';
    case DomesticWorker = 'domestic_worker';
}
