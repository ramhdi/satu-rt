<?php

namespace App\Actions\Mutations;

use App\Actions\Residents\ProjectResident;
use App\Enums\MutationType;
use App\Models\Mutation;
use App\Models\Resident;
use App\Models\Setting;
use App\Models\User;
use App\Support\Ledger\LedgerViolation;
use App\Support\Ledger\MutationLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Records one population event for a resident (spec §6.3). The resident's status and unit are
 * derived from the whole history, so an entry that would be impossible (a move-out for someone
 * already deceased, a backdated entry that breaks a later one) is refused as a validation error.
 */
final class RecordMutation
{
    /**
     * @param  array<string, mixed>  $data  type, occurred_on (Y-m-d), to_household_unit_id, external_address, notes
     */
    public function execute(Resident $resident, array $data, User $actor): Mutation
    {
        $valid = Validator::make($data, [
            'type' => ['required', Rule::enum(MutationType::class)],
            'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'to_household_unit_id' => ['nullable', 'uuid', Rule::exists('household_units', 'id')->whereNull('deleted_at')],
            'external_address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'occurred_on.before_or_equal' => 'Tanggal kejadian tidak boleh di masa depan.',
        ])->validate();

        $type = MutationType::from($valid['type']);

        return DB::transaction(function () use ($resident, $valid, $type, $actor): Mutation {
            // Serialise changes to one resident: the replay below must see a stable history.
            $resident = Resident::query()->whereKey($resident->getKey())->lockForUpdate()->firstOrFail();

            $this->assertRules($resident, $type, $valid);

            $mutation = new Mutation([
                'type' => $type,
                'resident_id' => $resident->getKey(),
                'occurred_on' => $valid['occurred_on'],
                'to_household_unit_id' => $type->setsUnit() ? ($valid['to_household_unit_id'] ?? null) : null,
                'external_address' => $valid['external_address'] ?? null,
                'notes' => $valid['notes'] ?? null,
                'recorded_by' => $actor->getKey(),
            ]);

            try {
                $result = MutationLedger::replay([...$this->effectiveMutations($resident), $mutation]);
            } catch (LedgerViolation $e) {
                throw ValidationException::withMessages(['type' => $e->getMessage()]);
            }

            // Where they were just before this event, even when it is backdated.
            $mutation->from_household_unit_id = $result['before'][spl_object_id($mutation)]->householdUnitId;
            $mutation->save();

            (new ProjectResident)->execute($resident, $result['state']);

            return $mutation;
        });
    }

    /**
     * @param  array<string, mixed>  $valid
     */
    private function assertRules(Resident $resident, MutationType $type, array $valid): void
    {
        $goLive = Setting::current()->go_live_date;

        if ($goLive === null) {
            throw ValidationException::withMessages(['occurred_on' => 'Tanggal mulai pakai (go-live) belum diisi di pengaturan RT.']);
        }

        // Everything up to go-live is the opening population (one `initial` entry per resident);
        // real movements start after it. This keeps the monthly report (R2) consistent.
        $date = $valid['occurred_on'];
        if ($type === MutationType::Initial && $date > $goLive->format('Y-m-d')) {
            throw ValidationException::withMessages(['occurred_on' => 'Data awal harus bertanggal paling lambat tanggal mulai pakai ('.$goLive->format('Y-m-d').').']);
        }
        if ($type !== MutationType::Initial && $date <= $goLive->format('Y-m-d')) {
            throw ValidationException::withMessages(['occurred_on' => 'Kejadian sampai tanggal mulai pakai ('.$goLive->format('Y-m-d').') dicatat sebagai data awal, bukan '.mb_strtolower($type->label()).'.']);
        }

        // Someone who lives here needs a house; a resident who is away (lives_here = false) may have none.
        if ($type->setsUnit() && $resident->lives_here && empty($valid['to_household_unit_id'])) {
            throw ValidationException::withMessages(['to_household_unit_id' => 'Rumah tujuan wajib diisi.']);
        }
    }

    /** @return list<Mutation> */
    private function effectiveMutations(Resident $resident): array
    {
        return array_values($resident->mutations()->whereNull('voided_at')->get()->all());
    }
}
