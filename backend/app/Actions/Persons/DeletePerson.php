<?php

namespace App\Actions\Persons;

use App\Models\Person;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Tombstones a person entered by mistake. Refused while anything depends on them; duplicates are
 * resolved with MergePersons instead.
 */
final class DeletePerson
{
    public function execute(Person $person): void
    {
        DB::transaction(function () use ($person): void {
            $person = Person::query()->whereKey($person->getKey())->lockForUpdate()->firstOrFail();

            $blockers = array_filter([
                'sebagai warga RT' => $person->resident()->exists(),
                'pada Kartu Keluarga' => $person->currentMembership()->exists(),
                'dengan dokumen yang tercatat' => $person->documents()->exists(),
            ]);

            if ($blockers !== []) {
                throw ValidationException::withMessages([
                    'person' => 'Orang ini masih terdaftar '.implode(', ', array_keys($blockers)).'. Gabungkan dengan data lain atau hapus keterkaitannya dulu.',
                ]);
            }

            $person->memberships()->get()->each->delete(); // closed history of a person who never existed
            $person->delete();
        });
    }
}
