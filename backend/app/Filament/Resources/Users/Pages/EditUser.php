<?php

namespace App\Filament\Resources\Users\Pages;

use App\Actions\Users\UpdateUser;
use App\Enums\UserRole;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Support\Domain;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        assert($record instanceof User);

        return Domain::run(function () use ($record, $data): User {
            $role = UserRole::tryFrom((string) ($data['role'] ?? ''));
            if ($role !== null && $role !== $record->role && Gate::denies('assignRole', [$record, $role])) {
                throw ValidationException::withMessages(['role' => 'Anda tidak berhak mengubah ke peran ini.']);
            }

            return (new UpdateUser)->execute($record, array_intersect_key($data, array_flip(['name', 'email', 'phone', 'role'])));
        });
    }
}
