<?php

namespace App\Filament\Resources\FamilyCards\Pages;

use App\Actions\FamilyCards\SaveFamilyCard;
use App\Filament\Resources\FamilyCards\FamilyCardResource;
use App\Filament\Support\Domain;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateFamilyCard extends CreateRecord
{
    protected static string $resource = FamilyCardResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $result = Domain::run(fn () => (new SaveFamilyCard)->execute(array_filter($data, fn ($v) => $v !== null && $v !== '')));

        return $result->model;
    }
}
