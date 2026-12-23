<?php

namespace App\Actions\Persons;

use App\Enums\FamilyRelationship;
use App\Models\FamilyCard;
use App\Models\FamilyCardMember;
use App\Models\Person;
use App\Models\PersonDocument;
use App\Models\Resident;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Merges a duplicate person into the one to keep (spec §6.5, head and superuser only): NIK
 * corrections and double entries. The duplicate is tombstoned; everything that pointed to it now
 * points to the kept person.
 *
 * Fields: the kept person's values win; a field the kept person lacks is filled from the
 * duplicate; `$takeFromDuplicate` names fields where the duplicate's value is preferred (a corrected
 * NIK, say). `field_sources` follows each field.
 *
 * Refused, with a message, when it cannot be done safely: both are residents (delete one resident
 * first), or both currently sit on different Kartu Keluarga (end one membership first).
 */
final class MergePersons
{
    /**
     * @param  list<string>  $takeFromDuplicate  names from Person::DOCUMENT_FIELDS
     */
    public function execute(Person $keep, Person $duplicate, array $takeFromDuplicate = []): Person
    {
        if ($keep->is($duplicate)) {
            throw ValidationException::withMessages(['person' => 'Tidak bisa menggabungkan data dengan dirinya sendiri.']);
        }

        $unknown = array_diff($takeFromDuplicate, Person::DOCUMENT_FIELDS);
        if ($unknown !== []) {
            throw ValidationException::withMessages(['take' => 'Kolom tidak dikenal: '.implode(', ', $unknown).'.']);
        }

        return DB::transaction(function () use ($keep, $duplicate, $takeFromDuplicate): Person {
            // Lock in a fixed order so two merges cannot deadlock each other.
            $locked = Person::query()->whereKey([$keep->getKey(), $duplicate->getKey()])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $keep = $locked->get($keep->getKey()) ?? throw ValidationException::withMessages(['person' => 'Data yang dipertahankan tidak ditemukan.']);
            $duplicate = $locked->get($duplicate->getKey()) ?? throw ValidationException::withMessages(['person' => 'Data ganda tidak ditemukan.']);

            $this->assertMergeable($keep, $duplicate);

            $moved = $this->moveRelations($keep, $duplicate);
            $merged = $this->mergedFields($keep, $duplicate, $takeFromDuplicate);

            // Free the duplicate's NIK before the kept person may take it (unique among live rows).
            $duplicate->delete();
            $keep->forceFill($merged)->save();

            Audit::record('persons_merged', 'duplicate person merged', $keep, [
                'duplicate_id' => $duplicate->getKey(),
                'fields_taken' => array_keys(array_filter($merged, fn ($v, $k) => $k !== 'field_sources', ARRAY_FILTER_USE_BOTH)),
                ...$moved,
            ]);

            return $keep->refresh();
        });
    }

    private function assertMergeable(Person $keep, Person $duplicate): void
    {
        if (Resident::query()->where('person_id', $keep->getKey())->exists() && Resident::query()->where('person_id', $duplicate->getKey())->exists()) {
            throw ValidationException::withMessages(['person' => 'Keduanya sudah terdaftar sebagai warga. Hapus data warga yang salah terlebih dahulu.']);
        }

        $keepOpen = FamilyCardMember::query()->where('person_id', $keep->getKey())->whereNull('left_on')->first();
        $dupOpen = FamilyCardMember::query()->where('person_id', $duplicate->getKey())->whereNull('left_on')->first();

        if ($keepOpen !== null && $dupOpen !== null && $keepOpen->family_card_id !== $dupOpen->family_card_id) {
            throw ValidationException::withMessages(['person' => 'Keduanya tercatat di Kartu Keluarga yang berbeda. Akhiri salah satu keanggotaan terlebih dahulu.']);
        }
    }

    /** @return array{residents_moved: int, memberships_moved: int, memberships_dropped: int, documents_moved: int, cards_repointed: int} */
    private function moveRelations(Person $keep, Person $duplicate): array
    {
        $residents = Resident::query()->where('person_id', $duplicate->getKey())->get();
        $residents->each(fn (Resident $r) => $r->forceFill(['person_id' => $keep->getKey()])->save());

        $kept = FamilyCardMember::query()->where('person_id', $keep->getKey())->get();
        $memberships = FamilyCardMember::query()->where('person_id', $duplicate->getKey())->get();
        $dropped = 0;
        foreach ($memberships as $membership) {
            $sameCard = $kept->where('family_card_id', $membership->family_card_id);

            // The same person listed twice on one card: drop the duplicate's row when it adds nothing
            // (both current, or the duplicate's is history and the kept person already has some there).
            // A current row of the duplicate against only past rows of the kept person is moved: that
            // person IS currently on the card.
            $redundant = $membership->left_on === null
                ? $sameCard->contains(fn (FamilyCardMember $k) => $k->left_on === null)
                : $sameCard->isNotEmpty();

            if ($redundant) {
                $membership->delete();
                $dropped++;

                // The duplicate was the card's head and the kept person is listed as something else: the
                // kept row takes over, otherwise the card keeps `head_person_id` but has no head member.
                $current = $sameCard->first(fn (FamilyCardMember $k) => $k->left_on === null);
                if ($membership->left_on === null && $membership->relationship === FamilyRelationship::Head && $current !== null && $current->relationship !== FamilyRelationship::Head) {
                    $current->forceFill(['relationship' => FamilyRelationship::Head, 'sequence' => $current->sequence ?? $membership->sequence])->save();
                }
            } else {
                $membership->forceFill(['person_id' => $keep->getKey()])->save();
            }
        }

        $documents = PersonDocument::query()->where('person_id', $duplicate->getKey())->get();
        $documents->each(fn (PersonDocument $d) => $d->forceFill(['person_id' => $keep->getKey()])->save());

        $cards = FamilyCard::query()->where('head_person_id', $duplicate->getKey())->get();
        $cards->each(fn (FamilyCard $c) => $c->forceFill(['head_person_id' => $keep->getKey()])->save());

        return [
            'residents_moved' => $residents->count(),
            'memberships_moved' => $memberships->count() - $dropped,
            'memberships_dropped' => $dropped,
            'documents_moved' => $documents->count(),
            'cards_repointed' => $cards->count(),
        ];
    }

    /**
     * @param  list<string>  $take
     * @return array<string, mixed>
     */
    private function mergedFields(Person $keep, Person $duplicate, array $take): array
    {
        $sources = $keep->field_sources ?? [];
        $changes = [];

        foreach (Person::DOCUMENT_FIELDS as $field) {
            $mine = $keep->getAttribute($field);
            $theirs = $duplicate->getAttribute($field);

            $useTheirs = $theirs !== null && ($mine === null || in_array($field, $take, true));
            if (! $useTheirs) {
                continue;
            }

            $changes[$field] = $duplicate->getRawOriginal($field);
            if (isset($duplicate->field_sources[$field])) {
                $sources[$field] = $duplicate->field_sources[$field];
            }
        }

        return [...$changes, 'field_sources' => $sources];
    }
}
