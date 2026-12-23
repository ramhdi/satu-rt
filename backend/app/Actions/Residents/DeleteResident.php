<?php

namespace App\Actions\Residents;

use App\Models\Resident;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Removes a resident that was registered by mistake, together with its mutations (they stop
 * counting in reports). Real history is never deleted: someone who left or died stays as moved out
 * or deceased. A reason is required for the audit trail.
 */
final class DeleteResident
{
    public function execute(Resident $resident, string $reason): void
    {
        Validator::make(['reason' => trim($reason)], ['reason' => ['required', 'string', 'min:3', 'max:500']], [
            'reason.required' => 'Alasan penghapusan wajib diisi.',
            'reason.min' => 'Alasan penghapusan terlalu singkat.',
        ])->validate();

        DB::transaction(function () use ($resident, $reason): void {
            $resident = Resident::query()->whereKey($resident->getKey())->lockForUpdate()->firstOrFail();

            $resident->mutations()->get()->each->delete();
            $resident->delete();

            Audit::record('resident_deleted', 'resident removed (registered by mistake)', $resident, ['reason' => trim($reason)]);
        });
    }
}
