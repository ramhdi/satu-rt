<?php

namespace App\Actions\Documents;

use App\Actions\FamilyCards\AddFamilyCardMember;
use App\Actions\FamilyCards\EndFamilyCardMembership;
use App\Actions\FamilyCards\MoveMemberToCard;
use App\Actions\FamilyCards\SaveFamilyCard;
use App\Actions\FamilyCards\UpdateFamilyCardMember;
use App\Actions\Mutations\RecordMutation;
use App\Actions\Persons\SavePerson;
use App\Actions\Residents\RegisterResident;
use App\Enums\DocumentType;
use App\Enums\FamilyRelationship;
use App\Enums\LeaveReason;
use App\Enums\ResidentStatus;
use App\Exceptions\DuplicateRecordException;
use App\Models\FamilyCard;
use App\Models\FamilyCardMember;
use App\Models\Person;
use App\Models\PersonDocument;
use App\Models\Resident;
use App\Models\User;
use App\Support\Audit;
use App\Support\Documents\ApplyResult;
use App\Support\Documents\DocumentPlan;
use App\Support\Documents\FieldChange;
use App\Support\Documents\FieldLabels;
use App\Support\Documents\PersonMatch;
use App\Support\Documents\SubjectPlan;
use App\Support\Warning;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Commits a reviewed KTP, KK or KIA in one transaction (spec §6.4, §7 step 6), through the normal
 * record Actions. Nothing is saved unless every decision the review needed has been made: a field
 * with no default needs a choice, an ambiguous person needs picking, anyone no longer listed on a
 * newer KK needs an answer (left, or still a member), a person on another KK needs a leave reason.
 *
 * The client sends the document as for ReviewDocument plus its decisions (see DocumentPayload).
 * Never put images or OCR text in the input: only the reviewed values.
 */
final class ApplyDocument
{
    /** @param array<string, mixed> $input */
    public function execute(array $input, User $actor): ApplyResult
    {
        return DB::transaction(function () use ($input, $actor): ApplyResult {
            $plan = (new PlanDocument)->build($input, lock: true);
            $this->assertDecided($plan);

            $warnings = [];
            $card = $this->saveCard($plan);
            $this->processDepartures($plan, $card, $actor, $warnings);

            $persons = [];
            $documents = [];
            $residents = [];
            foreach ($plan->subjects as $subject) {
                $person = $this->savePerson($plan, $subject, $warnings);
                $persons[$subject->key] = $person;

                $resident = $this->registerResident($subject, $person, $actor);
                if ($resident !== null) {
                    $residents[] = $resident;
                }

                $documents[] = PersonDocument::query()->create([
                    'person_id' => $person->getKey(),
                    'document_type' => $plan->type,
                    'family_card_id' => $plan->type === DocumentType::Kk ? $card?->getKey() : null,
                    'issued_on' => $plan->issuedOn,
                    'received_on' => $plan->receivedOn,
                    'recorded_by' => $actor->getKey(),
                ]);
            }

            if ($card !== null && ! $plan->card?->older) {
                $this->saveMemberships($plan, $card, $persons, $warnings);
            }

            Audit::record('document_applied', 'document applied', $card ?? reset($persons) ?: null, [
                'document_type' => $plan->type->value,
                'issued_on' => $plan->issuedOn,
                'people' => count($persons),
                'new_people' => count(array_filter($plan->subjects, fn (SubjectPlan $s) => $s->match->person === null)),
                'residents_registered' => count($residents),
                'departures' => count(array_filter($plan->payload['departures'] ?? [], fn (array $d) => $d['action'] === 'leave')),
            ], $actor);

            return new ApplyResult(array_values($persons), $documents, $card?->refresh(), $residents, $warnings);
        });
    }

    /** Refuses unless every decision the review asked for has been made. */
    private function assertDecided(DocumentPlan $plan): void
    {
        $errors = [];
        $add = function (string $key, string $message) use (&$errors): void {
            $errors[$key][] = $message;
        };

        foreach ($plan->subjects as $subject) {
            $name = $subject->fields['full_name'] ?? $subject->match->person->full_name ?? 'Orang ini';

            if ($subject->match->status === PersonMatch::AMBIGUOUS) {
                $add("{$subject->key}.person_id", "Beberapa orang cocok dengan {$name}. Pilih salah satu atau buat orang baru.");
            }

            foreach ($subject->changes as $change) {
                if ($this->resolve($change, $subject->input['choices'] ?? []) === null) {
                    $add("{$subject->key}.choices.{$change->field}", 'Pilih data lama atau baru untuk '.FieldLabels::of($change->field)." ({$name}).");
                }
            }

            if (! empty($subject->input['resident']) && $subject->isResident) {
                $add("{$subject->key}.resident", "{$name} sudah terdaftar sebagai warga.");
            }

            $skipsMembership = $plan->card?->older === true;
            if ($subject->membership === SubjectPlan::MOVE && $plan->type === DocumentType::Kk && ! $skipsMembership && empty($subject->input['leave_previous'])) {
                $add("{$subject->key}.leave_previous", "{$name} masih tercatat di Kartu Keluarga lain. Isi alasan dan tanggal keluar dari KK itu.");
            }
        }

        if ($plan->card !== null) {
            foreach ($plan->card->changes as $change) {
                if ($this->resolve($change, $plan->card->choices) === null) {
                    $add("card.choices.{$change->field}", 'Pilih data lama atau baru untuk '.FieldLabels::of($change->field).' (KK).');
                }
            }
        }

        $missingIds = array_column($plan->missing, 'person_id');
        $answered = array_column($plan->payload['departures'] ?? [], 'person_id');

        $unanswered = array_filter($plan->missing, fn (array $m) => ! in_array($m['person_id'], $answered, true));
        if ($unanswered !== []) {
            $add('departures', 'Belum ada jawaban untuk anggota yang tidak lagi tercantum di KK: '.implode(', ', array_column($unanswered, 'full_name')).'.');
        }
        foreach (array_diff($answered, $missingIds) as $stray) {
            $add('departures', "Orang dengan id {$stray} tidak termasuk anggota yang hilang dari KK ini.");
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * `new`, `keep`, or null when the user still has to choose.
     *
     * @param  array<string, string>  $choices
     */
    private function resolve(FieldChange $change, array $choices): ?string
    {
        return $choices[$change->field] ?? $change->default;
    }

    private function saveCard(DocumentPlan $plan): ?FamilyCard
    {
        $card = $plan->card;
        if ($card === null) {
            return null;
        }

        $kk = $plan->type === DocumentType::Kk;

        return $this->rekeyed('card', function () use ($card, $plan, $kk): FamilyCard {
            if ($card->card === null) {
                // A KIA only gives a partial header: the number, the head's name and the address.
                return (new SaveFamilyCard)->execute([
                    ...$card->fields,
                    'issued_on' => $kk ? $plan->issuedOn : null,
                    'is_partial' => $kk ? $card->partial : true,
                ])->model;
            }

            if (! $kk) {
                return $card->card; // a KIA never edits an existing header
            }

            $data = [];
            $keptSomething = false;
            foreach ($card->changes as $change) {
                if ($this->resolve($change, $card->choices) === FieldChange::NEW) {
                    $data[$change->field] = $card->fields[$change->field];
                } elseif ($change->isConflict()) {
                    $keptSomething = true;
                }
            }

            // The header's date follows the print the user took the values from.
            if ($plan->issuedOn !== null && ! $card->older && ! $keptSomething) {
                $data['issued_on'] = $plan->issuedOn;
            }
            if ($card->card->is_partial && ! $card->partial) {
                $data['is_partial'] = false;
            }

            return $data === [] ? $card->card : (new SaveFamilyCard)->execute($data, $card->card)->model;
        });
    }

    /**
     * @param  list<Warning>  $warnings
     */
    private function processDepartures(DocumentPlan $plan, ?FamilyCard $card, User $actor, array &$warnings): void
    {
        foreach ($plan->payload['departures'] ?? [] as $i => $departure) {
            if ($departure['action'] !== 'leave' || $card === null) {
                continue;
            }

            $this->rekeyed("departures.{$i}", function () use ($departure, $card, $actor, &$warnings): void {
                $member = FamilyCardMember::query()
                    ->where('family_card_id', $card->getKey())->where('person_id', $departure['person_id'])->whereNull('left_on')
                    ->lockForUpdate()->firstOrFail();

                (new EndFamilyCardMembership)->execute($member, $departure['left_on'], $departure['reason']);

                $resident = Resident::query()->where('person_id', $departure['person_id'])->first();
                if (! empty($departure['mutation'])) {
                    if ($resident === null) {
                        throw ValidationException::withMessages(['mutation' => 'Orang ini bukan warga, jadi tidak ada mutasi yang dicatat.']);
                    }
                    (new RecordMutation)->execute($resident, $departure['mutation'], $actor);
                } elseif ($resident?->status === ResidentStatus::Active && in_array($departure['reason'], [LeaveReason::Death->value, LeaveReason::Moved->value], true)) {
                    $warnings[] = new Warning(
                        'departure_without_mutation',
                        'Keluar dari KK dicatat, tetapi warga ini masih tercatat tinggal di RT. Catat mutasi meninggal atau pindah keluar.',
                        ['person_id' => $departure['person_id']],
                    );
                }
            });
        }
    }

    /**
     * @param  list<Warning>  $warnings
     */
    private function savePerson(DocumentPlan $plan, SubjectPlan $subject, array &$warnings): Person
    {
        $person = $subject->match->person;
        $choices = $subject->input['choices'] ?? [];

        if ($person === null) {
            $data = $subject->fields;
        } else {
            $data = [];
            foreach ($subject->changes as $change) {
                if ($this->resolve($change, $choices) === FieldChange::NEW) {
                    $data[$change->field] = $subject->fields[$change->field];
                }
            }
        }

        if ($person !== null && $data === [] && $subject->confirmed === []) {
            return $person;
        }

        return $this->rekeyed("{$subject->key}.fields", function () use ($data, $person, $plan, $subject, &$warnings): Person {
            $result = (new SavePerson)->execute($data, $person, ['doc' => $plan->type->value, 'issued_on' => $plan->issuedOn], $subject->confirmed);
            array_push($warnings, ...$result->warnings);

            return $result->model;
        });
    }

    private function registerResident(SubjectPlan $subject, Person $person, User $actor): ?Resident
    {
        $block = $subject->input['resident'] ?? null;
        if (empty($block)) {
            return null;
        }

        $mutation = $block['mutation'] ?? [];
        unset($block['mutation']);

        return $this->rekeyed("{$subject->key}.resident", fn (): Resident => (new RegisterResident)->execute($person, $block, $mutation, $actor));
    }

    /**
     * Departures first (the head may be the one leaving), then the people who stop being head, then everyone else.
     *
     * @param  array<string, Person>  $persons
     * @param  list<Warning>  $warnings
     */
    private function saveMemberships(DocumentPlan $plan, FamilyCard $card, array $persons, array &$warnings): void
    {
        $subjects = $plan->subjects;
        $stopsBeingHead = fn (SubjectPlan $s): bool => $s->current?->relationship === FamilyRelationship::Head
            && ($s->input['relationship'] ?? null) !== null && $s->input['relationship'] !== FamilyRelationship::Head->value;
        usort($subjects, fn (SubjectPlan $a, SubjectPlan $b) => (int) $stopsBeingHead($b) <=> (int) $stopsBeingHead($a));

        foreach ($subjects as $subject) {
            $person = $persons[$subject->key];
            $relationship = $subject->input['relationship'] ?? null;
            $sequence = $subject->input['sequence'] ?? null;

            $this->rekeyed($subject->key, function () use ($subject, $person, $card, $relationship, $sequence, $plan, &$warnings): void {
                match ($subject->membership) {
                    SubjectPlan::ADD => (new AddFamilyCardMember)->execute($card, $person, [
                        'relationship' => $relationship, 'sequence' => $sequence, 'joined_on' => $subject->input['joined_on'] ?? null,
                    ]),
                    SubjectPlan::UPDATE => $this->updateMembership($subject, $relationship, $sequence),
                    SubjectPlan::MOVE => $this->moveMembership($subject, $person, $card, $relationship, $sequence, $plan, $warnings),
                    default => null,
                };
            });
        }
    }

    private function updateMembership(SubjectPlan $subject, ?string $relationship, ?int $sequence): void
    {
        $current = $subject->current;
        $data = array_filter([
            'relationship' => $relationship !== null && $relationship !== $current?->relationship?->value ? $relationship : null,
            'sequence' => $sequence !== null && $sequence !== $current?->sequence ? $sequence : null,
        ], fn ($v) => $v !== null);

        if ($current !== null && $data !== []) {
            (new UpdateFamilyCardMember)->execute($current, $data);
        }
    }

    /** @param list<Warning> $warnings */
    private function moveMembership(SubjectPlan $subject, Person $person, FamilyCard $card, ?string $relationship, ?int $sequence, DocumentPlan $plan, array &$warnings): void
    {
        $leave = $subject->input['leave_previous'] ?? null;

        if ($leave === null) {
            // A KIA does not prove the child changed cards, so it leaves the existing membership alone.
            $warnings[] = new Warning('card_differs', "{$person->full_name} tercatat di Kartu Keluarga lain. Gunakan pindah KK jika memang berpindah.", ['person_id' => $person->getKey()]);

            return;
        }

        (new MoveMemberToCard)->execute($person, $card, $leave['left_on'], LeaveReason::from($leave['reason']), array_filter(
            ['relationship' => $relationship, 'sequence' => $sequence], fn ($v) => $v !== null,
        ));
    }

    /**
     * Runs a step; a validation error from it is reported under `$prefix` so the review form can show it
     * next to the right person. A duplicate NIK / KK keeps its own shape (it names the existing record).
     *
     * @template T
     *
     * @param  Closure(): T  $step
     * @return T
     */
    private function rekeyed(string $prefix, Closure $step): mixed
    {
        try {
            return $step();
        } catch (DuplicateRecordException $e) {
            throw $e;
        } catch (ValidationException $e) {
            $errors = [];
            foreach ($e->errors() as $key => $messages) {
                $errors[str_starts_with($key, $prefix) ? $key : "{$prefix}.{$key}"] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }
    }
}
