<?php

namespace App\Support\Documents;

use App\Enums\DocumentType;
use App\Enums\LegalAddress;
use App\Enums\Nationality;
use App\Enums\ResidentStatus;
use App\Models\Resident;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which documents still have to be chased (spec §6.2): derived from `person_documents`, never
 * stored. Only active residents are listed. Ages come from `birth_date`; people without one cannot
 * be classified by age and are left out of the KTP/KIA lists. Dates are Asia/Jakarta calendar dates.
 *
 *  - kk_missing:    legal resident (KTP/KK address in this RT) with no KK recorded
 *  - ktp_missing:   aged 17 or over (WNI), no KTP recorded
 *  - kia_missing:   under 17, no KIA recorded
 *  - turning_17:    under 17 now, turns 17 within the next 90 days
 */
final class DocumentChecklist
{
    public const KK_MISSING = 'kk_missing';

    public const KTP_MISSING = 'ktp_missing';

    public const KIA_MISSING = 'kia_missing';

    public const TURNING_17 = 'turning_17';

    public const KEYS = [self::KK_MISSING, self::KTP_MISSING, self::KIA_MISSING, self::TURNING_17];

    public const ADULT_AGE = 17;

    public const LOOKAHEAD_DAYS = 90;

    /**
     * Residents that appear under one checklist key.
     *
     * @return Builder<Resident>
     */
    public static function residents(string $key, ?CarbonImmutable $today = null): Builder
    {
        $today ??= CarbonImmutable::today();
        $adultBirthCutoff = $today->subYearsNoOverflow(self::ADULT_AGE); // born on or before this day = 17 or older

        $query = Resident::query()->where('status', ResidentStatus::Active->value);

        return match ($key) {
            self::KK_MISSING => $query
                ->where('legal_address', LegalAddress::InRt->value)
                ->whereDoesntHave('person.documents', fn (Builder $q) => $q->where('document_type', DocumentType::Kk->value)),
            self::KTP_MISSING => $query
                ->whereHas('person', fn (Builder $q) => $q
                    ->where('nationality', Nationality::Wni->value)
                    ->whereDate('birth_date', '<=', $adultBirthCutoff->toDateString()))
                ->whereDoesntHave('person.documents', fn (Builder $q) => $q->where('document_type', DocumentType::Ktp->value)),
            self::KIA_MISSING => $query
                ->whereHas('person', fn (Builder $q) => $q->whereDate('birth_date', '>', $adultBirthCutoff->toDateString()))
                ->whereDoesntHave('person.documents', fn (Builder $q) => $q->where('document_type', DocumentType::Kia->value)),
            self::TURNING_17 => $query
                ->whereHas('person', fn (Builder $q) => $q
                    ->whereDate('birth_date', '>', $adultBirthCutoff->toDateString())
                    ->whereDate('birth_date', '<=', $today->addDays(self::LOOKAHEAD_DAYS)->subYearsNoOverflow(self::ADULT_AGE)->toDateString())),
            default => throw new \InvalidArgumentException("Unknown checklist key: {$key}"),
        };
    }

    /**
     * The checklist keys that apply to one resident.
     *
     * @return list<string>
     */
    public static function forResident(Resident $resident, ?CarbonImmutable $today = null): array
    {
        return array_values(array_filter(
            self::KEYS,
            fn (string $key): bool => self::residents($key, $today)->whereKey($resident->getKey())->exists(),
        ));
    }

    /**
     * Counts for the dashboard (spec §9).
     *
     * @return array<string, int>
     */
    public static function counts(?CarbonImmutable $today = null): array
    {
        return collect(self::KEYS)->mapWithKeys(fn (string $key): array => [$key => self::residents($key, $today)->count()])->all();
    }
}
