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

    /** Bahasa Indonesia name for messages and reports. */
    public function label(): string
    {
        return match ($this) {
            self::Initial => 'Data awal',
            self::Birth => 'Kelahiran',
            self::Death => 'Kematian',
            self::MoveIn => 'Pindah masuk',
            self::MoveOut => 'Pindah keluar',
            self::MoveWithin => 'Pindah rumah (dalam RT)',
        };
    }

    /** Whether the resident has a household unit after this mutation. */
    public function setsUnit(): bool
    {
        return match ($this) {
            self::Initial, self::Birth, self::MoveIn, self::MoveWithin => true,
            self::Death, self::MoveOut => false,
        };
    }

    /** Effect on the number of active residents: +1 arrives, -1 leaves, 0 no change. */
    public function populationDelta(): int
    {
        return match ($this) {
            self::Initial, self::Birth, self::MoveIn => 1,
            self::Death, self::MoveOut => -1,
            self::MoveWithin => 0,
        };
    }
}
