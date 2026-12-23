<?php

namespace App\Filament\Resources\HouseholdUnits\Pages;

use App\Filament\Resources\HouseholdUnits\HouseholdUnitResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListHouseholdUnits extends ListRecords
{
    protected static string $resource = HouseholdUnitResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
