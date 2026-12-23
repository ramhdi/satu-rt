<?php

namespace App\Support;

use App\Enums\Sex;
use Carbon\CarbonImmutable;

/** The fields encoded in a well-formed (16 digit) NIK. */
final readonly class NikParts
{
    public function __construct(
        public string $provinceCode,
        public string $regencyCode,
        public string $districtCode,
        /** Day of month, already reduced by 40 for women. */
        public int $birthDay,
        public int $birthMonth,
        /** Two-digit year exactly as encoded. */
        public int $birthYearTwoDigits,
        /** Null when the encoded day/month/year is not a real date. */
        public ?CarbonImmutable $birthDate,
        public Sex $sex,
        public string $serial,
    ) {}
}
