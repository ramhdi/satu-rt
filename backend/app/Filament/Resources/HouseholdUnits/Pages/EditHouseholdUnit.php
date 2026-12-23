<?php

namespace App\Filament\Resources\HouseholdUnits\Pages;

use App\Actions\Units\DeleteHouseholdUnit;
use App\Actions\Units\SaveHouseholdUnit;
use App\Filament\Resources\HouseholdUnits\HouseholdUnitResource;
use App\Filament\Support\Domain;
use App\Models\HouseholdUnit;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditHouseholdUnit extends EditRecord
{
    protected static string $resource = HouseholdUnitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->using(fn (HouseholdUnit $record) => Domain::run(fn () => (new DeleteHouseholdUnit)->execute($record))),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        assert($record instanceof HouseholdUnit);
        $result = Domain::run(fn () => (new SaveHouseholdUnit)->execute($data, $record));
        Domain::warn($result->warnings);

        return $result->model;
    }
}
