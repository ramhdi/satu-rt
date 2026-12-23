<?php

namespace App\Actions\Mutations;

use App\Enums\MutationType;
use App\Enums\ResidentStatus;
use App\Models\FamilyCard;
use App\Models\Mutation;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves a whole family: one mutation per member who is a resident, created together
 * (all or nothing). Members who are not residents (a partial KK) or are not in the right state are
 * skipped and reported (spec §6.3).
 */
final class MoveFamily
{
    /**
     * @param  array<string, mixed>  $data  type (move_within, move_out or move_in), occurred_on, to_household_unit_id, external_address, notes
     * @param  list<string>|null  $residentIds  only these residents (someone stays behind); default: every eligible member
     * @return array{mutations: list<Mutation>, skipped: list<array{person: string, reason: string}>}
     */
    public function execute(FamilyCard $card, array $data, User $actor, ?array $residentIds = null): array
    {
        $type = MutationType::tryFrom((string) ($data['type'] ?? ''));
        $needs = match ($type) {
            MutationType::MoveWithin, MutationType::MoveOut => ResidentStatus::Active,
            MutationType::MoveIn => ResidentStatus::MovedOut,
            default => throw ValidationException::withMessages(['type' => 'Pindah keluarga hanya untuk pindah rumah, pindah keluar atau pindah masuk.']),
        };

        return DB::transaction(function () use ($card, $data, $actor, $residentIds, $needs): array {
            // Printed order on the KK, so the outcome (and which member is named in an error) is predictable.
            $members = $card->currentMembers()->with('person')->orderByRaw('sequence nulls last')->orderBy('id')->get();
            $residents = Resident::query()
                ->whereIn('person_id', $members->pluck('person_id'))
                ->when($residentIds !== null, fn ($query) => $query->whereKey($residentIds))
                ->lockForUpdate()
                ->get()
                ->keyBy('person_id');

            $mutations = [];
            $skipped = [];

            foreach ($members as $member) {
                $name = $member->person->full_name ?? 'Anggota';
                $resident = $residents->get($member->person_id);

                if ($resident === null) {
                    if ($residentIds === null) {
                        $skipped[] = ['person' => $name, 'reason' => 'bukan warga RT ini'];
                    }

                    continue;
                }

                if ($resident->status !== $needs) {
                    $skipped[] = ['person' => $name, 'reason' => $resident->status->label()];

                    continue;
                }

                try {
                    $mutations[] = (new RecordMutation)->execute($resident, $data, $actor);
                } catch (ValidationException $e) {
                    // Name the member: "which of the six people failed?" is the first question.
                    throw ValidationException::withMessages(
                        collect($e->errors())->map(fn (array $messages) => array_map(fn (string $m) => "{$name}: {$m}", $messages))->all(),
                    );
                }
            }

            if ($mutations === []) {
                throw ValidationException::withMessages(['family_card' => 'Tidak ada anggota keluarga yang dapat dipindahkan.']);
            }

            return ['mutations' => $mutations, 'skipped' => $skipped];
        });
    }
}
