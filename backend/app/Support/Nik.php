<?php

namespace App\Support;

use App\Enums\Sex;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * NIK = 16 digits: PPKKCC DDMMYY SSSS (province, regency, district, birth date, serial).
 * The day is increased by 40 for women. Spec §6.5.
 *
 * Validation only ever produces *warnings*: real documents contain inconsistent data, so a
 * warning never blocks saving. Region codes are not checked (no code table is bundled).
 * The Dart client mirrors this class; both are tested against docs/fixtures/nik_vectors.json.
 */
final class Nik
{
    public const INVALID_FORMAT = 'nik_invalid_format';

    public const INVALID_BIRTHDATE = 'nik_invalid_birthdate';

    public const ZERO_SERIAL = 'nik_zero_serial';

    public const BIRTHDATE_MISMATCH = 'nik_birthdate_mismatch';

    public const SEX_MISMATCH = 'nik_sex_mismatch';

    /**
     * Century is not encoded: a two-digit year is read as 20YY unless that would be a future
     * date, then 19YY. A person born before 1926 can therefore be read a century too late, which
     * is why the birth-date comparison below ignores the century.
     */
    public static function parse(string $nik, ?CarbonInterface $today = null): ?NikParts
    {
        if (preg_match('/^\d{16}$/', $nik) !== 1) {
            return null;
        }

        $day = (int) substr($nik, 6, 2);
        $month = (int) substr($nik, 8, 2);
        $yy = (int) substr($nik, 10, 2);

        $sex = $day > 40 ? Sex::Female : Sex::Male;
        if ($day > 40) {
            $day -= 40;
        }

        $today = CarbonImmutable::parse(($today ?? CarbonImmutable::today())->toDateString());

        return new NikParts(
            provinceCode: substr($nik, 0, 2),
            regencyCode: substr($nik, 2, 2),
            districtCode: substr($nik, 4, 2),
            birthDay: $day,
            birthMonth: $month,
            birthYearTwoDigits: $yy,
            birthDate: self::resolveBirthDate($day, $month, $yy, $today),
            sex: $sex,
            serial: substr($nik, 12, 4),
        );
    }

    /**
     * @return list<string> warning codes, empty when the NIK is consistent with the given data
     */
    public static function warnings(
        string $nik,
        ?CarbonInterface $birthDate = null,
        ?Sex $sex = null,
        ?CarbonInterface $today = null,
    ): array {
        $parts = self::parse($nik, $today);
        if ($parts === null) {
            return [self::INVALID_FORMAT];
        }

        $warnings = [];

        if ($parts->birthDate === null) {
            $warnings[] = self::INVALID_BIRTHDATE;
        }

        if ($parts->serial === '0000') {
            $warnings[] = self::ZERO_SERIAL;
        }

        if ($birthDate !== null && $parts->birthDate !== null && ! self::sameDayMonthYear($birthDate, $parts)) {
            $warnings[] = self::BIRTHDATE_MISMATCH;
        }

        if ($sex !== null && $sex !== $parts->sex) {
            $warnings[] = self::SEX_MISMATCH;
        }

        return $warnings;
    }

    private static function resolveBirthDate(int $day, int $month, int $yy, CarbonImmutable $today): ?CarbonImmutable
    {
        $thisCentury = 2000 + $yy;
        if (checkdate($month, $day, $thisCentury)) {
            $date = CarbonImmutable::createFromDate($thisCentury, $month, $day)->startOfDay();
            if ($date->lessThanOrEqualTo($today)) {
                return $date;
            }
        }

        $lastCentury = 1900 + $yy;
        if (checkdate($month, $day, $lastCentury)) {
            return CarbonImmutable::createFromDate($lastCentury, $month, $day)->startOfDay();
        }

        return null;
    }

    private static function sameDayMonthYear(CarbonInterface $birthDate, NikParts $parts): bool
    {
        return $birthDate->day === $parts->birthDay
            && $birthDate->month === $parts->birthMonth
            && $birthDate->year % 100 === $parts->birthYearTwoDigits;
    }
}
