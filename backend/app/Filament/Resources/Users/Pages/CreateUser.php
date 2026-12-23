<?php

namespace App\Filament\Resources\Users\Pages;

use App\Actions\Users\CreateUser as CreateUserAction;
use App\Enums\UserRole;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\Domain;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return Domain::run(function () use ($data): User {
            $role = UserRole::tryFrom((string) ($data['role'] ?? ''));
            if ($role === null || Gate::denies('create', [User::class, $role])) {
                throw ValidationException::withMessages(['role' => 'Anda tidak berhak membuat akun dengan peran ini.']);
            }

            return (new CreateUserAction)->execute([...$data, 'must_change_password' => true]);
        });
    }
}
