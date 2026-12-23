<?php

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * RT-internal value list: also enforced by a database CHECK constraint (spec §6.1).
 */
enum ResidentStatus: string
{
    use HasValues;

    case Active = 'active';
    case MovedOut = 'moved_out';
    case Deceased = 'deceased';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'warga aktif',
            self::MovedOut => 'sudah pindah keluar',
            self::Deceased => 'sudah meninggal',
        };
    }
}
