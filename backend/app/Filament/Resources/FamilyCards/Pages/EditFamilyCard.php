<?php

namespace App\Filament\Resources\FamilyCards\Pages;

use App\Actions\FamilyCards\DeleteFamilyCard;
use App\Actions\FamilyCards\SaveFamilyCard;
use App\Filament\Resources\FamilyCards\FamilyCardResource;
use App\Filament\Support\Domain;
use App\Models\FamilyCard;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditFamilyCard extends EditRecord
{
    protected static string $resource = FamilyCardResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->using(fn (FamilyCard $record) => Domain::run(fn () => (new DeleteFamilyCard)->execute($record)))];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        assert($record instanceof FamilyCard);

        return Domain::run(fn () => (new SaveFamilyCard)->execute($data, $record))->model;
    }
}
