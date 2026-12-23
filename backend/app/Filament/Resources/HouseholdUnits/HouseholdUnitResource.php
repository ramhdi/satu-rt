<?php

namespace App\Filament\Resources\HouseholdUnits;

use App\Actions\Units\DeleteHouseholdUnit;
use App\Enums\ResidentStatus;
use App\Filament\Resources\HouseholdUnits\Pages\CreateHouseholdUnit;
use App\Filament\Resources\HouseholdUnits\Pages\EditHouseholdUnit;
use App\Filament\Resources\HouseholdUnits\Pages\ListHouseholdUnits;
use App\Filament\Support\Domain;
use App\Models\HouseholdUnit;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class HouseholdUnitResource extends Resource
{
    protected static ?string $model = HouseholdUnit::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHomeModern;

    protected static ?string $slug = 'household-units';

    protected static ?string $modelLabel = 'rumah';

    protected static ?string $pluralModelLabel = 'rumah';

    protected static ?string $navigationLabel = 'Rumah';

    protected static ?int $navigationSort = 30;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('address')->label('Alamat')->required()->maxLength(255),
            TextInput::make('label')->label('Sebutan (misal: Rumah Pak Budi)')->maxLength(100),
            TextInput::make('owner_name')->label('Nama pemilik')->maxLength(150),
            TextInput::make('owner_phone')->label('Telepon pemilik')->tel()->maxLength(30),
            TextInput::make('latitude')->label('Lintang')->numeric()->minValue(-90)->maxValue(90),
            TextInput::make('longitude')->label('Bujur')->numeric()->minValue(-180)->maxValue(180),
            Textarea::make('notes')->label('Catatan')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount(['residents' => fn ($q) => $q->where('status', ResidentStatus::Active->value)]))
            ->columns([
                TextColumn::make('label')->label('Sebutan')->searchable()->placeholder('-'),
                TextColumn::make('address')->label('Alamat')->searchable()->wrap(),
                TextColumn::make('owner_name')->label('Pemilik')->searchable()->placeholder('-'),
                TextColumn::make('residents_count')->label('Penghuni')->sortable(),
            ])
            ->filters([
                Filter::make('vacant')->label('Kosong')->query(fn (Builder $query) => $query->whereDoesntHave('residents', fn ($q) => $q->where('status', ResidentStatus::Active->value))),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->using(fn (HouseholdUnit $record) => Domain::run(fn () => (new DeleteHouseholdUnit)->execute($record))),
            ])
            ->defaultSort('address');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListHouseholdUnits::route('/'),
            'create' => CreateHouseholdUnit::route('/create'),
            'edit' => EditHouseholdUnit::route('/{record}/edit'),
        ];
    }
}
