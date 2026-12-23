<?php

namespace App\Actions\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Edits profile fields and the role. The username never changes (it stays reserved). */
final class UpdateUser
{
    /**
     * @param  array<string, mixed>  $data  any of name, email, phone, role
     */
    public function execute(User $user, array $data): User
    {
        $valid = Validator::make($data, [
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->getKey())],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'role' => ['sometimes', 'required', Rule::enum(UserRole::class)],
        ])->validate();

        return DB::transaction(function () use ($user, $valid): User {
            $user = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if (isset($valid['role'])) {
                $role = UserRole::from($valid['role']);

                if ($role !== $user->role) {
                    UserInvariants::assertNotLastActiveSuperuser($user, 'role');

                    if ($role === UserRole::Head && $user->is_active) {
                        UserInvariants::assertNoOtherActiveHead($user, 'role');
                    }
                }

                $valid['role'] = $role;
            }

            $user->fill($valid)->save();

            return $user;
        });
    }
}
