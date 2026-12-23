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

    /** Everyone with an active account may read population data and export reports (spec §3). */
    public function canEnterData(): bool
    {
        return in_array($this, [self::Superuser, self::Head, self::Secretary], true);
    }

    /** Void mutations, merge persons, edit settings, audit log, manage accounts and devices. */
    public function isAdministrative(): bool
    {
        return $this === self::Superuser || $this === self::Head;
    }

    /** Roles a head may create and manage; the superuser manages all. */
    public function isHeadManageable(): bool
    {
        return $this === self::Secretary || $this === self::Treasurer;
    }
}
