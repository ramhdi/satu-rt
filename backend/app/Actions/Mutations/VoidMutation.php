<?php

namespace App\Actions\Mutations;

use App\Actions\Residents\ProjectResident;
use App\Models\Mutation;
use App\Models\Resident;
use App\Models\User;
use App\Support\Ledger\LedgerViolation;
use App\Support\Ledger\MutationLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Cancels a mutation that was entered by mistake. Mutations are never edited or deleted; the
 * resident's state is recomputed from the remaining ones, and the void is refused if a later
 * mutation depends on this one (spec §6.3).
 */
final class VoidMutation
{
    public function execute(Mutation $mutation, string $reason, User $actor): Mutation
    {
        Validator::make(['reason' => trim($reason)], ['reason' => ['required', 'string', 'min:3', 'max:500']], [
            'reason.required' => 'Alasan pembatalan wajib diisi.',
            'reason.min' => 'Alasan pembatalan terlalu singkat.',
        ])->validate();

        return DB::transaction(function () use ($mutation, $reason, $actor): Mutation {
            $resident = Resident::query()->whereKey($mutation->resident_id)->lockForUpdate()->firstOrFail();
            $mutation = Mutation::query()->whereKey($mutation->getKey())->firstOrFail();

            if ($mutation->isVoided()) {
                throw ValidationException::withMessages(['mutation' => 'Mutasi ini sudah dibatalkan.']);
            }

            $remaining = $resident->mutations()->whereNull('voided_at')->whereKeyNot($mutation->getKey())->get()->all();

            if ($remaining === []) {
                throw ValidationException::withMessages(['mutation' => 'Ini satu-satunya mutasi warga tersebut. Hapus data warga jika salah input.']);
            }

            try {
                $result = MutationLedger::replay($remaining);
            } catch (LedgerViolation $e) {
                throw ValidationException::withMessages([
                    'mutation' => 'Tidak dapat dibatalkan karena mutasi setelahnya bergantung padanya. '.$e->getMessage(),
                ]);
            }

            $mutation->forceFill([
                'voided_at' => now(),
                'voided_by' => $actor->getKey(),
                'void_reason' => trim($reason),
            ])->save();

            (new ProjectResident)->execute($resident, $result['state']);

            return $mutation;
        });
    }
}
