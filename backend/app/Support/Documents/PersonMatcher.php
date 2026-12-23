<?php

namespace App\Support\Documents;

use App\Models\Person;

/**
 * Finds the person a document belongs to (spec §6.4): by NIK; failing that by name + birth date,
 * narrowed by the mother's name. A name match is only trusted automatically when it is a single
 * person and the two NIKs cannot contradict each other; otherwise the user decides.
 */
final class PersonMatcher
{
    /**
     * @param  array<string, mixed>  $fields  the person's fields on the document
     * @param  string|null  $personId  the user's explicit choice
     * @param  bool  $createNew  the user's explicit "this is a new person"
     */
    public static function find(array $fields, ?string $personId = null, bool $createNew = false, bool $lock = false): PersonMatch
    {
        if ($personId !== null) {
            $person = Person::query()->whereKey($personId)->when($lock, fn ($q) => $q->lockForUpdate())->first();

            return $person === null ? new PersonMatch(PersonMatch::NEW) : new PersonMatch(PersonMatch::MATCHED, $person, 'chosen');
        }

        if ($createNew) {
            return new PersonMatch(PersonMatch::NEW);
        }

        $nik = FieldDiff::text($fields['nik'] ?? null);
        if ($nik !== null) {
            $person = Person::query()->where('nik', $nik)->when($lock, fn ($q) => $q->lockForUpdate())->first();
            if ($person !== null) {
                return new PersonMatch(PersonMatch::MATCHED, $person, 'nik');
            }
        }

        $name = FieldDiff::text($fields['full_name'] ?? null);
        $birth = FieldDiff::text($fields['birth_date'] ?? null);
        if ($name === null || $birth === null) {
            return new PersonMatch(PersonMatch::NEW);
        }

        /** @var list<Person> $candidates */
        $candidates = Person::query()
            ->whereRaw('lower(full_name) = ?', [mb_strtolower($name)])
            ->whereDate('birth_date', $birth)
            ->orderBy('id')
            ->get()->all();

        if (count($candidates) > 1) {
            $mother = FieldDiff::text($fields['mother_name'] ?? null);
            if ($mother !== null) {
                $narrowed = array_values(array_filter($candidates, fn (Person $p) => $p->mother_name !== null && FieldDiff::same($p->mother_name, $mother)));
                if (count($narrowed) === 1) {
                    $candidates = $narrowed;
                }
            }
        }

        if ($candidates === []) {
            return new PersonMatch(PersonMatch::NEW);
        }

        $only = $candidates[0];
        $contradicts = $nik !== null && $only->nik !== null; // different NIK, same name and birth date: twin, or a NIK correction

        if (count($candidates) === 1 && ! $contradicts) {
            if ($lock) {
                $only = Person::query()->whereKey($only->getKey())->lockForUpdate()->firstOrFail();
            }

            return new PersonMatch(PersonMatch::MATCHED, $only, 'name_birth_date');
        }

        return new PersonMatch(PersonMatch::AMBIGUOUS, null, null, $candidates);
    }
}
