<?php

namespace App\Filament\Resources\Persons\Pages;

use App\Actions\Persons\SavePerson;
use App\Filament\Resources\Persons\PersonResource;
use App\Filament\Support\Domain;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreatePerson extends CreateRecord
{
    protected static string $resource = PersonResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $result = Domain::run(fn () => (new SavePerson)->execute(array_filter($data, fn ($v) => $v !== null && $v !== '')));
        Domain::warn($result->warnings);

        return $result->model;
    }
}
