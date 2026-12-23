<?php

namespace App\Filament\Resources\Persons;

use App\Actions\Persons\DeletePerson;
use App\Enums\BloodType;
use App\Enums\Education;
use App\Enums\MaritalStatus;
use App\Enums\Nationality;
use App\Enums\Religion;
use App\Enums\Sex;
use App\Filament\Resources\Persons\Pages\CreatePerson;
use App\Filament\Resources\Persons\Pages\EditPerson;
use App\Filament\Resources\Persons\Pages\ListPersons;
use App\Filament\Support\Domain;
use App\Models\Person;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PersonResource extends Resource
{
    protected static ?string $model = Person::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?string $slug = 'persons';

    protected static ?string $modelLabel = 'orang';

    protected static ?string $pluralModelLabel = 'orang';

    protected static ?string $navigationLabel = 'Data orang';

    protected static ?string $recordTitleAttribute = 'full_name';

    protected static ?int $navigationSort = 10;

    /** @return array<string, string> */
    public static function sexOptions(): array
    {
        return ['male' => 'Laki-laki', 'female' => 'Perempuan'];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Identitas')->columns(2)->schema([
                TextInput::make('nik')->label('NIK')->length(16)->inputMode('numeric')->regex('/^[0-9]{16}$/')->validationMessages(['regex' => 'NIK harus 16 digit angka.'])->helperText('Kosongkan bila belum punya (misal bayi baru lahir).'),
                TextInput::make('full_name')->label('Nama lengkap')->required()->maxLength(150),
                TextInput::make('birth_place')->label('Tempat lahir')->maxLength(100),
                DatePicker::make('birth_date')->label('Tanggal lahir')->maxDate(now()),
                Select::make('sex')->label('Jenis kelamin')->options(self::sexOptions())->required(),
                Select::make('blood_type')->label('Golongan darah')->options(self::options(BloodType::class)),
                Select::make('religion')->label('Agama')->options(self::options(Religion::class)),
                TextInput::make('belief_organization')->label('Organisasi kepercayaan')->maxLength(150),
            ]),
            Section::make('Status dan pekerjaan')->columns(2)->schema([
                Select::make('marital_status')->label('Status perkawinan')->options(self::options(MaritalStatus::class)),
                DatePicker::make('marital_status_date')->label('Tanggal perkawinan/perceraian'),
                Select::make('education')->label('Pendidikan')->options(self::options(Education::class)),
                TextInput::make('occupation')->label('Pekerjaan')->maxLength(150),
                Select::make('nationality')->label('Kewarganegaraan')->options(self::options(Nationality::class))->default('wni')->required(),
                TextInput::make('passport_number')->label('No. paspor')->maxLength(50),
                TextInput::make('kitap_number')->label('No. KITAP')->maxLength(50),
            ]),
            Section::make('Lainnya')->columns(2)->schema([
                TextInput::make('father_name')->label('Nama ayah')->maxLength(150),
                TextInput::make('mother_name')->label('Nama ibu')->maxLength(150),
                TextInput::make('birth_certificate_number')->label('No. akta kelahiran')->maxLength(50),
                TextInput::make('id_card_address')->label('Alamat di KTP')->maxLength(255),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('full_name')->label('Nama')->searchable()->sortable(),
                TextColumn::make('nik')->label('NIK')->searchable()->placeholder('-')->copyable(),
                TextColumn::make('sex')->label('JK')->formatStateUsing(fn ($state) => self::sexOptions()[$state instanceof Sex ? $state->value : $state] ?? '-'),
                TextColumn::make('birth_date')->label('Tanggal lahir')->date('d M Y')->sortable()->placeholder('-'),
                TextColumn::make('resident.status')->label('Warga')->formatStateUsing(fn ($state) => $state?->label() ?? 'Bukan warga')->badge(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->using(fn (Person $record) => Domain::run(fn () => (new DeletePerson)->execute($record))),
            ])
            ->defaultSort('full_name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPersons::route('/'),
            'create' => CreatePerson::route('/create'),
            'edit' => EditPerson::route('/{record}/edit'),
        ];
    }

    /**
     * @param  class-string<BackedEnum>  $enum
     * @return array<string, string>
     */
    private static function options(string $enum): array
    {
        $options = [];
        foreach ($enum::cases() as $case) {
            $options[(string) $case->value] = method_exists($case, 'label') ? $case->label() : str_replace('_', ' ', (string) $case->value);
        }

        return $options;
    }
}
