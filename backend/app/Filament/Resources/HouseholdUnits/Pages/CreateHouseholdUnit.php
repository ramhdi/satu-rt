<?php

namespace App\Filament\Resources\HouseholdUnits\Pages;

use App\Actions\Units\SaveHouseholdUnit;
use App\Filament\Resources\HouseholdUnits\HouseholdUnitResource;
use App\Filament\Support\Domain;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateHouseholdUnit extends CreateRecord
{
    protected static string $resource = HouseholdUnitResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        $result = Domain::run(fn () => (new SaveHouseholdUnit)->execute($data));
        Domain::warn($result->warnings);

        return $result->model;
    }
}
