<?php

namespace App\Enums\Concerns;

trait HasValues
{
    /**
     * All backing values, e.g. for validation rules and CHECK constraints.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
