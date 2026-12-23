<?php

namespace App\Actions\Persons;

use App\Actions\Support\SaveResult;
use App\Exceptions\DuplicateRecordException;
use App\Models\Person;
use App\Support\Nik;
use App\Support\Warning;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Manual create/edit of the facts on a person (spec §6.2). Scans go through ApplyDocument instead,
 * which also records the document; both write `field_sources`.
 *
 * A NIK that belongs to someone else blocks the save and names that person. NIK inconsistencies
 * and possible duplicates are only warnings (spec §6.5).
 */
final class SavePerson
{
    /**
     * @param  array<string, mixed>  $data  any of Person::DOCUMENT_FIELDS (full_name and sex are required on create)
     * @param  array{doc: string, issued_on: ?string}|null  $source  the document the values come from; null means typed by hand
     * @param  list<string>  $touch  fields whose value is unchanged but now confirmed by `$source` (its date moves forward)
     * @return SaveResult<Person>
     */
    public function execute(array $data, ?Person $person = null, ?array $source = null, array $touch = []): SaveResult
    {
        $valid = Validator::make($data, PersonRules::rules($person === null), PersonRules::messages())->validate();

        $isNew = $person === null;
        $person ??= new Person;
        $person->fill($valid);

        $this->assertNikIsFree($person);

        try {
            $saved = DB::transaction(function () use ($person, $isNew, $valid, $source, $touch): Person {
                $this->recordSources($person, $isNew, array_keys($valid), $source, $touch);
                $person->save();

                return $person;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Two people saving the same NIK at once: the database index is the last line of defence.
            $this->assertNikIsFree($person);

            throw $e;
        }

        return new SaveResult($saved, $this->warnings($saved));
    }

    private function assertNikIsFree(Person $person): void
    {
        if ($person->nik === null) {
            return;
        }

        $other = Person::query()->where('nik', $person->nik)->when($person->exists, fn ($query) => $query->whereKeyNot($person->getKey()))->first();

        if ($other !== null) {
            throw DuplicateRecordException::of('nik', "NIK sudah terdaftar atas nama {$other->full_name}.", $other);
        }
    }

    /**
     * Stamps `field_sources`. Hand-edited fields become `manual` without a date, so the next scan
     * that disagrees makes the user choose instead of silently overwriting a correction (spec §6.4).
     * Values taken from a document carry that document's type and issue date.
     *
     * @param  list<string>  $given  keys that were passed in
     * @param  array{doc: string, issued_on: ?string}|null  $source
     * @param  list<string>  $touch
     */
    private function recordSources(Person $person, bool $isNew, array $given, ?array $source, array $touch): void
    {
        $changed = $isNew
            ? array_filter($given, fn (string $key) => in_array($key, Person::DOCUMENT_FIELDS, true) && $person->getAttribute($key) !== null)
            : array_keys(array_intersect_key($person->getDirty(), array_flip(Person::DOCUMENT_FIELDS)));

        $changed = array_values(array_unique([...$changed, ...array_intersect($touch, Person::DOCUMENT_FIELDS)]));

        if ($changed === []) {
            return;
        }

        $stamp = ['doc' => $source['doc'] ?? 'manual', 'issued_on' => $source['issued_on'] ?? null];
        $sources = $person->field_sources ?? [];
        foreach ($changed as $field) {
            $sources[$field] = $stamp;
        }
        $person->field_sources = $sources;
    }

    /** @return list<Warning> */
    private function warnings(Person $person): array
    {
        $warnings = [];

        if ($person->nik !== null) {
            foreach (Nik::warnings($person->nik, $person->birth_date, $person->sex) as $code) {
                $warnings[] = Warning::fromNik($code);
            }
        }

        if ($person->birth_date !== null) {
            $twins = Person::query()
                ->whereKeyNot($person->getKey())
                ->whereRaw('lower(full_name) = ?', [mb_strtolower($person->full_name)])
                ->whereDate('birth_date', $person->birth_date->toDateString())
                ->where(fn ($query) => $person->nik === null ? $query : $query->whereNull('nik'))
                ->pluck('id')->all();

            if ($twins !== []) {
                $warnings[] = new Warning('possible_duplicate_person', 'Ada orang lain dengan nama dan tanggal lahir yang sama. Mungkin data ganda.', ['person_ids' => $twins]);
            }
        }

        return $warnings;
    }
}
