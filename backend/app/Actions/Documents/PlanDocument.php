<?php

namespace App\Actions\Documents;

use App\Actions\FamilyCards\FamilyCardRules;
use App\Actions\Persons\PersonRules;
use App\Enums\DocumentType;
use App\Enums\LegalAddress;
use App\Enums\Sex;
use App\Models\FamilyCard;
use App\Models\FamilyCardMember;
use App\Models\Person;
use App\Models\Resident;
use App\Models\Setting;
use App\Support\Documents\CardPlan;
use App\Support\Documents\DocumentPayload;
use App\Support\Documents\DocumentPlan;
use App\Support\Documents\FieldDiff;
use App\Support\Documents\PersonMatch;
use App\Support\Documents\PersonMatcher;
use App\Support\Documents\SubjectPlan;
use App\Support\Nik;
use App\Support\Warning;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Works out what applying a document would do (spec §6.4): who the people are, which fields differ
 * and what the default for each is, which family card it is, who is new, who is no longer listed.
 * Reads only (with `$lock`, it locks the rows it found so the apply step sees them unchanged).
 */
final class PlanDocument
{
    /** @param array<string, mixed> $input */
    public function build(array $input, bool $lock = false): DocumentPlan
    {
        $payload = DocumentPayload::validate($input);
        $type = DocumentType::from($payload['document_type']);
        $issuedOn = $payload['issued_on'] ?? null;
        $warnings = [];

        $card = isset($payload['card']) ? $this->planCard($type, $payload['card'], $issuedOn, $lock) : null;
        // A card without a number (a KIA that did not print one) cannot be tracked: only the person is applied.
        if ($card !== null && ($card->fields['family_card_number'] ?? null) === null) {
            $card = null;
        }

        $subjects = [];
        if ($type === DocumentType::Kk) {
            foreach (array_values($payload['members']) as $i => $member) {
                $subjects[] = $this->planSubject("members.{$i}", $member, $type, $issuedOn, $card, $lock);
            }
        } else {
            $subjects[] = $this->planSubject('person', $payload['person'], $type, $issuedOn, $card, $lock);
        }
        $this->assertDistinctPeople($subjects);

        if ($card?->older) {
            $warnings[] = new Warning('older_kk', 'KK ini lebih lama dari data KK yang tersimpan. Susunan anggota keluarga tidak diubah.');
        }

        return new DocumentPlan($type, $issuedOn, $payload['received_on'], $subjects, $card, $this->missingMembers($type, $card, $subjects), $warnings, $payload);
    }

    /**
     * @param  array<string, mixed>  $card
     */
    private function planCard(DocumentType $type, array $card, ?string $issuedOn, bool $lock): CardPlan
    {
        $fields = $this->present($card['fields']);
        $unknown = array_diff(array_keys($fields), ['family_card_number', ...FamilyCardRules::PRINTED_FIELDS]);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['card.fields' => 'Kolom KK tidak dikenal: '.implode(', ', $unknown).'.']);
        }

        $number = FieldDiff::text($fields['family_card_number'] ?? null);
        $existing = $number === null ? null : FamilyCard::query()->where('family_card_number', $number)->when($lock, fn ($q) => $q->lockForUpdate())->first();

        $this->validateFields($fields, FamilyCardRules::rules($existing === null && $number !== null), FamilyCardRules::messages(), 'card.fields');

        $partial = (bool) ($card['is_partial'] ?? false);
        $older = $existing?->issued_on !== null && $issuedOn !== null && $issuedOn < $existing->issued_on->toDateString();
        $changes = [];
        $confirmed = [];

        if ($existing !== null && $type === DocumentType::Kk) {
            // Every header field shares one date: the card's issue date. A header made from a KIA has none and takes the KK.
            $date = $existing->issued_on?->toDateString();
            $sources = $date === null && $existing->is_partial ? [] : array_fill_keys(FamilyCardRules::PRINTED_FIELDS, ['doc' => 'kk', 'issued_on' => $date]);
            ['changes' => $changes, 'confirmed' => $confirmed] = FieldDiff::compare($existing->getRawOriginal() ?: [], $fields, $sources, $issuedOn, FamilyCardRules::PRINTED_FIELDS);
        }

        return new CardPlan($existing === null ? CardPlan::NEW : CardPlan::MATCHED, $existing, $fields, $changes, $confirmed, $card['choices'] ?? [], $older, $partial);
    }

    /**
     * @param  array<string, mixed>  $subject
     */
    private function planSubject(string $key, array $subject, DocumentType $type, ?string $issuedOn, ?CardPlan $card, bool $lock): SubjectPlan
    {
        $fields = $this->present($subject['fields']);
        $unknown = array_diff(array_keys($fields), Person::DOCUMENT_FIELDS);
        if ($unknown !== []) {
            throw ValidationException::withMessages(["{$key}.fields" => 'Kolom tidak dikenal: '.implode(', ', $unknown).'.']);
        }

        $personId = $subject['person_id'] ?? null;
        $match = PersonMatcher::find($fields, $personId, (bool) ($subject['create_new'] ?? false), $lock);
        if ($personId !== null && $match->status === PersonMatch::NEW) {
            throw ValidationException::withMessages(["{$key}.person_id" => 'Orang yang dipilih tidak ditemukan.']);
        }

        $person = $match->person;
        $this->validateFields($fields, PersonRules::rules($person === null), PersonRules::messages(), "{$key}.fields");

        $changes = [];
        $confirmed = [];
        if ($person !== null) {
            ['changes' => $changes, 'confirmed' => $confirmed] = FieldDiff::compare(
                $person->getRawOriginal() ?: [], $fields, $person->field_sources ?? [], $issuedOn, Person::DOCUMENT_FIELDS,
            );
        }

        [$membership, $current] = $this->planMembership($person, $card);
        $address = $subject['address'] ?? [];
        if ($card !== null && $type === DocumentType::Kk) {
            $address = Arr::only($card->fields, ['rt', 'rw', 'village']);
        }

        return new SubjectPlan(
            $key, $subject, $match, $fields, $changes, $confirmed, $membership, $current,
            $person !== null && Resident::query()->where('person_id', $person->getKey())->exists(),
            $this->suggestLegalAddress($address),
            $this->nikWarnings($fields, $person),
        );
    }

    /** @return array{string, ?FamilyCardMember} */
    private function planMembership(?Person $person, ?CardPlan $card): array
    {
        if ($card === null) {
            return [SubjectPlan::NONE, null];
        }

        $current = $person === null ? null : FamilyCardMember::query()->where('person_id', $person->getKey())->whereNull('left_on')->first();

        return match (true) {
            $current === null => [SubjectPlan::ADD, null],
            $card->card !== null && $current->family_card_id === $card->card->getKey() => [SubjectPlan::UPDATE, $current],
            default => [SubjectPlan::MOVE, $current],
        };
    }

    /**
     * @param  list<SubjectPlan>  $subjects
     * @return list<array{person_id: string, full_name: string, relationship: ?string, is_resident: bool}>
     */
    private function missingMembers(DocumentType $type, ?CardPlan $card, array $subjects): array
    {
        // Only a full, not older KK says who is on the card. A KIA or a partial KK lists a subset by design.
        if ($type !== DocumentType::Kk || $card === null || $card->card === null || $card->partial || $card->older) {
            return [];
        }

        $listed = array_filter(array_map(fn (SubjectPlan $s) => $s->match->person?->getKey(), $subjects));

        $missing = [];
        foreach ($card->card->currentMembers()->with('person')->get() as $member) {
            if (in_array($member->person_id, $listed, true)) {
                continue;
            }
            $missing[] = [
                'person_id' => $member->person_id,
                'full_name' => $member->person->full_name ?? '-',
                'relationship' => $member->relationship?->value,
                'is_resident' => Resident::query()->where('person_id', $member->person_id)->exists(),
            ];
        }

        return $missing;
    }

    /** @param list<SubjectPlan> $subjects */
    private function assertDistinctPeople(array $subjects): void
    {
        $seen = [];
        foreach ($subjects as $subject) {
            // Two rows with one NIK are one person, whether or not we already know them.
            $identity = $subject->match->person?->getKey() ?? FieldDiff::text($subject->fields['nik'] ?? null);
            if ($identity === null) {
                continue;
            }
            if (isset($seen[$identity])) {
                throw ValidationException::withMessages([$subject->key => 'Orang yang sama muncul lebih dari sekali dalam dokumen ini.']);
            }
            $seen[$identity] = true;
        }
    }

    /**
     * RT/RW and village of the document equal the RT's own: the person's KTP/KK address is in this RT.
     *
     * @param  array<string, mixed>  $address
     */
    private function suggestLegalAddress(array $address): ?string
    {
        $settings = Setting::current();
        $mine = [$settings->rt_number, $settings->rw_number, $settings->village];
        $theirs = [$address['rt'] ?? null, $address['rw'] ?? null, $address['village'] ?? null];

        if (in_array(null, $mine, true) || in_array(null, $theirs, true)) {
            return null;
        }

        $normalise = fn (string $v): string => mb_strtoupper(ltrim(trim($v), '0'));

        return array_map($normalise, $mine) === array_map($normalise, array_map('strval', $theirs)) ? LegalAddress::InRt->value : null;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return list<Warning>
     */
    private function nikWarnings(array $fields, ?Person $person): array
    {
        $nik = FieldDiff::text($fields['nik'] ?? $person?->nik);
        if ($nik === null) {
            return [];
        }

        $birth = FieldDiff::text($fields['birth_date'] ?? $person?->birth_date);
        $sex = FieldDiff::text($fields['sex'] ?? $person?->sex);

        return array_map(
            Warning::fromNik(...),
            Nik::warnings($nik, $birth === null ? null : CarbonImmutable::parse($birth), $sex === null ? null : Sex::tryFrom($sex)),
        );
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function present(array $values): array
    {
        return array_filter($values, fn ($v) => $v !== null && $v !== '');
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  array<string, list<mixed>>  $rules
     * @param  array<string, string>  $messages
     */
    private function validateFields(array $fields, array $rules, array $messages, string $prefix): void
    {
        $validator = Validator::make($fields, $rules, $messages);
        if ($validator->fails()) {
            throw ValidationException::withMessages(collect($validator->errors()->toArray())->mapWithKeys(fn ($m, $k) => ["{$prefix}.{$k}" => $m])->all());
        }
    }
}
