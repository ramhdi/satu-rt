<?php

namespace App\Filament\Resources\Residents;

use App\Enums\ResidentStatus;
use App\Filament\Resources\Residents\Pages\CreateResident;
use App\Filament\Resources\Residents\Pages\EditResident;
use App\Filament\Resources\Residents\Pages\ListResidents;
use App\Filament\Support\Options;
use App\Models\HouseholdUnit;
use App\Models\Person;
use App\Models\Resident;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ResidentResource extends Resource
{
    protected static ?string $model = Resident::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $slug = 'residents';

    protected static ?string $modelLabel = 'warga';

    protected static ?string $pluralModelLabel = 'warga';

    protected static ?string $navigationLabel = 'Warga';

    protected static ?int $navigationSort = 5;

    /** @return array<string, string> */
    public static function statusOptions(): array
    {
        $options = [];
        foreach (ResidentStatus::cases() as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Orang')->columns(2)->schema([
                Select::make('person_id')->label('Orang')->required()->searchable()
                    ->getSearchResultsUsing(fn (string $search) => Person::query()->whereDoesntHave('resident')->whereRaw('lower(full_name) like ?', ['%'.mb_strtolower($search).'%'])->limit(20)->pluck('full_name', 'id')->all())
                    ->getOptionLabelUsing(fn ($value) => Person::query()->whereKey($value)->value('full_name'))
                    ->helperText('Orang harus sudah ada di Data orang (atau dibuat lewat pindai dokumen).')
                    ->visibleOn('create'),
            ]),
            Section::make('Hubungan dengan RT')->columns(2)->schema([
                Select::make('legal_address')->label('Alamat KTP/KK')->options(Options::legalAddress())->required()->default('in_rt'),
                Select::make('living_arrangement')->label('Status tempat tinggal')->options(Options::livingArrangement())->required()->default('own_home'),
                Select::make('stay_reason')->label('Alasan tinggal (bila alamat KTP di luar RT)')->options(Options::stayReason()),
                DatePicker::make('expected_until')->label('Perkiraan sampai'),
                Toggle::make('lives_here')->label('Tinggal di sini')->default(true),
                TextInput::make('phone')->label('Telepon')->tel()->maxLength(30),
                Textarea::make('notes')->label('Catatan')->columnSpanFull(),
            ]),
            Section::make('Mutasi pertama')->columns(2)->visibleOn('create')->schema([
                Select::make('mutation_type')->label('Jenis')->options(['initial' => 'Data awal (warga sebelum aplikasi dipakai)', 'birth' => 'Kelahiran', 'move_in' => 'Pindah masuk'])->required()->default('initial'),
                DatePicker::make('mutation_date')->label('Tanggal kejadian')->required()->maxDate(now()),
                Select::make('mutation_unit')->label('Rumah')->searchable()
                    ->getSearchResultsUsing(fn (string $search) => HouseholdUnit::query()->where(fn (Builder $q) => $q->whereRaw('lower(address) like ?', ['%'.mb_strtolower($search).'%'])->orWhereRaw('lower(label) like ?', ['%'.mb_strtolower($search).'%']))->limit(20)->get()->mapWithKeys(fn (HouseholdUnit $u) => [$u->id => $u->displayName()])->all())
                    ->getOptionLabelUsing(fn ($value) => HouseholdUnit::query()->whereKey($value)->first()?->displayName()),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['person', 'householdUnit']))
            ->columns([
                TextColumn::make('person.full_name')->label('Nama')->searchable(query: fn (Builder $q, string $s) => $q->whereHas('person', fn ($p) => $p->whereRaw('lower(full_name) like ?', ['%'.mb_strtolower($s).'%'])))
                    ->sortable(query: fn (Builder $q, string $dir) => $q->orderBy(Person::query()->select('full_name')->whereColumn('persons.id', 'residents.person_id')->limit(1), $dir === 'desc' ? 'desc' : 'asc')),
                TextColumn::make('status')->label('Status')->badge()->formatStateUsing(fn ($state) => $state->label())->color(fn ($state) => match (true) {
                    $state === ResidentStatus::Active => 'success',
                    $state === ResidentStatus::Deceased => 'danger',
                    default => 'gray',
                }),
                TextColumn::make('householdUnit.label')->label('Rumah')->formatStateUsing(fn ($state, Resident $record) => $record->householdUnit?->displayName() ?? '-'),
                TextColumn::make('legal_address')->label('Alamat KTP')->formatStateUsing(fn ($state) => $state->value === 'in_rt' ? 'Di RT' : 'Di luar RT'),
                IconColumn::make('lives_here')->label('Tinggal di sini')->boolean(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(self::statusOptions())->default('active'),
                SelectFilter::make('legal_address')->label('Alamat KTP')->options(Options::legalAddress()),
                SelectFilter::make('living_arrangement')->label('Tempat tinggal')->options(Options::livingArrangement()),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListResidents::route('/'),
            'create' => CreateResident::route('/create'),
            'edit' => EditResident::route('/{record}/edit'),
        ];
    }
}
