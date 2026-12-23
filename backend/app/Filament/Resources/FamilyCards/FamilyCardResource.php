<?php

namespace App\Filament\Resources\FamilyCards;

use App\Actions\FamilyCards\DeleteFamilyCard;
use App\Filament\Resources\FamilyCards\Pages\CreateFamilyCard;
use App\Filament\Resources\FamilyCards\Pages\EditFamilyCard;
use App\Filament\Resources\FamilyCards\Pages\ListFamilyCards;
use App\Filament\Resources\FamilyCards\RelationManagers\MembersRelationManager;
use App\Filament\Support\Domain;
use App\Models\FamilyCard;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class FamilyCardResource extends Resource
{
    protected static ?string $model = FamilyCard::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $slug = 'family-cards';

    protected static ?string $modelLabel = 'Kartu Keluarga';

    protected static ?string $pluralModelLabel = 'Kartu Keluarga';

    protected static ?string $navigationLabel = 'Kartu Keluarga';

    protected static ?string $recordTitleAttribute = 'head_name';

    protected static ?int $navigationSort = 20;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('family_card_number')->label('Nomor KK')->inputMode('numeric')->length(16)->regex('/^[0-9]{16}$/')->validationMessages(['regex' => 'Nomor KK harus 16 digit angka.']),
            TextInput::make('head_name')->label('Nama kepala keluarga')->required()->maxLength(150),
            TextInput::make('address')->label('Alamat')->required()->maxLength(255)->columnSpanFull(),
            TextInput::make('rt')->label('RT')->maxLength(10),
            TextInput::make('rw')->label('RW')->maxLength(10),
            TextInput::make('village')->label('Desa/Kelurahan')->maxLength(100),
            TextInput::make('district')->label('Kecamatan')->maxLength(100),
            TextInput::make('city')->label('Kabupaten/Kota')->maxLength(100),
            TextInput::make('province')->label('Provinsi')->maxLength(100),
            TextInput::make('postal_code')->label('Kode pos')->maxLength(10),
            DatePicker::make('issued_on')->label('Tanggal terbit'),
            Toggle::make('is_partial')->label('KK sebagian (hanya anggota yang tinggal di sini dicatat)'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount(['members' => fn ($q) => $q->whereNull('left_on')]))
            ->columns([
                TextColumn::make('head_name')->label('Kepala keluarga')->searchable()->sortable(),
                TextColumn::make('family_card_number')->label('Nomor KK')->searchable()->placeholder('-')->copyable(),
                TextColumn::make('address')->label('Alamat')->wrap()->limit(60),
                TextColumn::make('members_count')->label('Anggota')->sortable(),
                IconColumn::make('is_partial')->label('Sebagian')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->using(fn (FamilyCard $record) => Domain::run(fn () => (new DeleteFamilyCard)->execute($record))),
            ])
            ->defaultSort('head_name');
    }

    public static function getRelations(): array
    {
        return [MembersRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFamilyCards::route('/'),
            'create' => CreateFamilyCard::route('/create'),
            'edit' => EditFamilyCard::route('/{record}/edit'),
        ];
    }
}
