<?php

namespace App\Actions\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class CreateUser
{
    /**
     * @param  array<string, mixed>  $data  name, username, password, role; optional email, phone,
     *                                      must_change_password (default true: whoever creates the account knows the password)
     */
    public function execute(array $data): User
    {
        if (isset($data['username']) && is_string($data['username'])) {
            $data['username'] = strtolower(trim($data['username']));
        }

        $valid = Validator::make($data, [
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'regex:/^[a-z0-9._]{3,32}$/', Rule::unique('users', 'username')],
            'password' => ['required', 'string', 'min:8', 'max:72'],
            'role' => ['required', Rule::enum(UserRole::class)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:30'],
            'must_change_password' => ['nullable', 'boolean'],
        ], [
            'username.regex' => 'Nama pengguna 3–32 karakter: huruf kecil, angka, titik atau garis bawah.',
            'username.unique' => 'Nama pengguna sudah dipakai (nama pengguna tetap dicadangkan walau akunnya nonaktif).',
        ])->validate();

        return DB::transaction(function () use ($valid): User {
            $role = UserRole::from($valid['role']);

            if ($role === UserRole::Head) {
                UserInvariants::assertNoOtherActiveHead(null, 'role');
            }

            return User::query()->create([
                'name' => $valid['name'],
                'username' => $valid['username'],
                'password' => $valid['password'],
                'role' => $role,
                'email' => $valid['email'] ?? null,
                'phone' => $valid['phone'] ?? null,
                'must_change_password' => (bool) ($valid['must_change_password'] ?? true),
                'is_active' => true,
            ]);
        });
    }
}
