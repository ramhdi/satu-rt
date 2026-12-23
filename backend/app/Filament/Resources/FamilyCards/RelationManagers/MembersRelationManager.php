<?php

namespace App\Filament\Resources\FamilyCards\RelationManagers;

use App\Actions\FamilyCards\AddFamilyCardMember;
use App\Actions\FamilyCards\EndFamilyCardMembership;
use App\Actions\FamilyCards\UpdateFamilyCardMember;
use App\Filament\Support\Domain;
use App\Filament\Support\Options;
use App\Models\FamilyCard;
use App\Models\FamilyCardMember;
use App\Models\Person;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Members of a Kartu Keluarga: current by default, former members on request. All changes go through the membership Actions. */
class MembersRelationManager extends RelationManager
{
    protected static string $relationship = 'members';

    protected static ?string $title = 'Anggota keluarga';

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('relationship')->label('Hubungan dalam keluarga')->options(Options::relationship()),
            TextInput::make('sequence')->label('Nomor urut di KK')->numeric()->minValue(1)->maxValue(99),
            DatePicker::make('joined_on')->label('Tanggal bergabung'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('person'))
            ->columns([
                TextColumn::make('sequence')->label('No.')->sortable(),
                TextColumn::make('person.full_name')->label('Nama'),
                TextColumn::make('relationship')->label('Hubungan')->formatStateUsing(fn ($state) => $state instanceof \BackedEnum ? (Options::relationship()[(string) $state->value] ?? '-') : '-'),
                TextColumn::make('joined_on')->label('Bergabung')->date('d M Y')->placeholder('-'),
                TextColumn::make('left_on')->label('Keluar')->date('d M Y')->placeholder('-'),
                TextColumn::make('leave_reason')->label('Alasan')->formatStateUsing(fn ($state) => $state instanceof \BackedEnum ? (Options::leaveReason()[(string) $state->value] ?? '-') : '-'),
            ])
            ->filters([
                TernaryFilter::make('current')->label('Anggota')->placeholder('Saat ini')->trueLabel('Semua')->falseLabel('Sudah keluar')
                    ->queries(true: fn (Builder $q) => $q, false: fn (Builder $q) => $q->whereNotNull('left_on'), blank: fn (Builder $q) => $q->whereNull('left_on')),
            ])
            ->headerActions([
                Action::make('add')->label('Tambah anggota')->icon('heroicon-o-plus')
                    ->authorize(fn () => auth()->user()?->can('create', FamilyCardMember::class) ?? false)
                    ->schema([
                        Select::make('person_id')->label('Orang')->required()->searchable()
                            ->getSearchResultsUsing(fn (string $search) => Person::query()->whereRaw('lower(full_name) like ?', ['%'.mb_strtolower($search).'%'])->limit(20)->pluck('full_name', 'id')->all())
                            ->getOptionLabelUsing(fn ($value) => Person::query()->whereKey($value)->value('full_name')),
                        Select::make('relationship')->label('Hubungan dalam keluarga')->options(Options::relationship()),
                        TextInput::make('sequence')->label('Nomor urut di KK')->numeric(),
                        DatePicker::make('joined_on')->label('Tanggal bergabung'),
                    ])
                    ->action(function (array $data): void {
                        $card = $this->getOwnerRecord();
                        assert($card instanceof FamilyCard);
                        $person = Person::query()->whereKey($data['person_id'])->firstOrFail();
                        Domain::run(fn () => (new AddFamilyCardMember)->execute($card, $person, array_filter($data, fn ($v, $k) => $k !== 'person_id' && $v !== null && $v !== '', ARRAY_FILTER_USE_BOTH)));
                        Notification::make()->success()->title('Anggota ditambahkan')->send();
                    }),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (FamilyCardMember $record) => $record->left_on === null)
                    ->using(fn (Model $record, array $data) => Domain::run(fn () => (new UpdateFamilyCardMember)->execute($record instanceof FamilyCardMember ? $record : throw new \LogicException, $data))),
                Action::make('end')->label('Keluarkan')->icon('heroicon-o-arrow-right-start-on-rectangle')->color('warning')
                    ->visible(fn (FamilyCardMember $record) => $record->left_on === null)
                    ->authorize(fn (FamilyCardMember $record) => auth()->user()?->can('update', $record) ?? false)
                    ->modalDescription('Hanya mengakhiri keanggotaan di KK ini. Catat meninggal atau pindah keluar secara terpisah di menu Mutasi.')
                    ->schema([
                        DatePicker::make('left_on')->label('Tanggal keluar')->required()->maxDate(now()),
                        Select::make('leave_reason')->label('Alasan')->options(Options::leaveReason())->required(),
                    ])
                    ->action(fn (FamilyCardMember $record, array $data) => Domain::run(fn () => (new EndFamilyCardMembership)->execute($record, $data['left_on'], $data['leave_reason']))),
            ])
            ->defaultSort('sequence');
    }
}
