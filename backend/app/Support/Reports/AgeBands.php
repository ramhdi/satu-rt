<?php

namespace App\Support\Reports;

/** Age groups of spec §9. Ages are completed years on the report date; `null` = birth date unknown. */
final class AgeBands
{
    /** @var list<string> 5-year bands up to 75+ */
    public const DETAILED = ['0-4', '5-9', '10-14', '15-19', '20-24', '25-29', '30-34', '35-39', '40-44', '45-49', '50-54', '55-59', '60-64', '65-69', '70-74', '75+'];

    /** @var list<string> */
    public const SUMMARY = ['0-4', '5-14', '15-64', '65+'];

    public const UNKNOWN = 'unknown';

    public static function detailed(?int $age): string
    {
        if ($age === null || $age < 0) {
            return self::UNKNOWN;
        }

        return $age >= 75 ? '75+' : (intdiv($age, 5) * 5).'-'.(intdiv($age, 5) * 5 + 4);
    }

    public static function summary(?int $age): string
    {
        return match (true) {
            $age === null || $age < 0 => self::UNKNOWN,
            $age <= 4 => '0-4',
            $age <= 14 => '5-14',
            $age <= 64 => '15-64',
            default => '65+',
        };
    }

    public static function label(string $band): string
    {
        return match ($band) {
            self::UNKNOWN => 'Tanggal lahir tidak diketahui',
            '0-4' => '0–4 tahun (balita)',
            '75+' => '75 tahun ke atas',
            '65+' => '65 tahun ke atas',
            default => str_replace('-', '–', $band).' tahun',
        };
    }
}
