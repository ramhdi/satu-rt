<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * RT-internal value list: also enforced by a database CHECK constraint (spec §6.1).
 */
enum LivingArrangement: string
{
    use HasValues;

    case OwnHome = 'own_home';
    case RentedHouse = 'rented_house';
    case Boarding = 'boarding';
    case WithRelatives = 'with_relatives';
    case Other = 'other';
}
