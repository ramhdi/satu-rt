<?php

namespace App\Actions\Users;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Handover to a newly elected Ketua RT (spec §3). */
final class TransferHead
{
    /**
     * The outgoing head becomes a secretary, or is deactivated with $deactivateOld.
     * Only an active secretary or treasurer can take over.
     */
    public function execute(User $new, bool $deactivateOld = false): User
    {
        return DB::transaction(function () use ($new, $deactivateOld): User {
            $new = User::query()->whereKey($new->getKey())->lockForUpdate()->firstOrFail();

            if ($new->role === UserRole::Head && $new->is_active) {
                throw ValidationException::withMessages(['user' => 'Pengguna ini sudah menjadi Ketua RT.']);
            }

            if (! $new->is_active || ! $new->role->isHeadManageable()) {
                throw ValidationException::withMessages(['user' => 'Ketua RT baru harus pengguna aktif dengan peran Sekretaris atau Bendahara.']);
            }

            $old = User::query()->where('role', UserRole::Head->value)->where('is_active', true)->lockForUpdate()->first();

            if ($old !== null) {
                // The old head moves first: the database allows only one active head at a time.
                if ($deactivateOld) {
                    (new DeactivateUser)->execute($old);
                }

                $old->forceFill(['role' => UserRole::Secretary])->save();
            }

            $new->forceFill(['role' => UserRole::Head])->save();

            Audit::record('head_transferred', 'head role transferred', $new, [
                'previous_head_id' => $old?->getKey(),
                'previous_head_deactivated' => $old !== null && $deactivateOld,
            ]);

            return $new;
        });
    }
}
