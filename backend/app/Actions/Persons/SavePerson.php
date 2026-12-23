<?php

namespace App\Actions\Persons;

use App\Actions\Support\SaveResult;
use App\Enums\BloodType;
use App\Enums\Education;
use App\Enums\MaritalStatus;
use App\Enums\Nationality;
use App\Enums\Religion;
use App\Enums\Sex;
use App\Exceptions\DuplicateRecordException;
use App\Models\Person;
use App\Support\Nik;
use App\Support\Warning;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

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
     * @return SaveResult<Person>
     */
    public function execute(array $data, ?Person $person = null): SaveResult
    {
        $required = $person === null ? 'required' : 'sometimes';
        $optional = ['sometimes', 'nullable'];

        $valid = Validator::make($data, [
            'nik' => [...$optional, 'regex:/^[0-9]{16}$/'],
            'full_name' => [$required, 'string', 'max:150'],
            'birth_place' => [...$optional, 'string', 'max:100'],
            'birth_date' => [...$optional, 'date_format:Y-m-d', 'before_or_equal:today'],
            'sex' => [$required, Rule::enum(Sex::class)],
            'religion' => [...$optional, Rule::enum(Religion::class)],
            'belief_organization' => [...$optional, 'string', 'max:150'],
            'blood_type' => [...$optional, Rule::enum(BloodType::class)],
            'marital_status' => [...$optional, Rule::enum(MaritalStatus::class)],
            'marital_status_date' => [...$optional, 'date_format:Y-m-d'],
            'education' => [...$optional, Rule::enum(Education::class)],
            'occupation' => [...$optional, 'string', 'max:150'],
            'nationality' => ['sometimes', Rule::enum(Nationality::class)],
            'passport_number' => [...$optional, 'string', 'max:50'],
            'kitap_number' => [...$optional, 'string', 'max:50'],
            'birth_certificate_number' => [...$optional, 'string', 'max:50'],
            'father_name' => [...$optional, 'string', 'max:150'],
            'mother_name' => [...$optional, 'string', 'max:150'],
            'id_card_address' => [...$optional, 'string', 'max:255'],
        ], [
            'nik.regex' => 'NIK harus 16 digit angka.',
            'birth_date.before_or_equal' => 'Tanggal lahir tidak boleh di masa depan.',
        ])->validate();

        $isNew = $person === null;
        $person ??= new Person;
        $person->fill($valid);

        $this->assertNikIsFree($person);

        try {
            $saved = DB::transaction(function () use ($person, $isNew): Person {
                $this->recordManualSources($person, $isNew);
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
     * A hand-edited field no longer comes from the document that last set it. Marking it `manual`
     * (no date) means the next scan that disagrees makes the user choose, instead of silently
     * overwriting or ignoring a correction (spec §6.4: a missing date gives no default).
     */
    private function recordManualSources(Person $person, bool $isNew): void
    {
        $changed = $isNew
            ? array_keys(array_filter($person->getAttributes(), fn ($value, $key) => in_array($key, Person::DOCUMENT_FIELDS, true) && $value !== null, ARRAY_FILTER_USE_BOTH))
            : array_keys(array_intersect_key($person->getDirty(), array_flip(Person::DOCUMENT_FIELDS)));

        if ($changed === []) {
            return;
        }

        $sources = $person->field_sources ?? [];
        foreach ($changed as $field) {
            $sources[$field] = ['doc' => 'manual', 'issued_on' => null];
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
