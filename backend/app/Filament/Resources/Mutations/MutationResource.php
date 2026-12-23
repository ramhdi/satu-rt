<?php

namespace App\Filament\Resources\Mutations;

use App\Actions\Mutations\VoidMutation;
use App\Filament\Resources\Mutations\Pages\ListMutations;
use App\Filament\Support\Domain;
use App\Filament\Support\Options;
use App\Models\Mutation;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/** Population events. Append-only: no create or edit page here (record them from a resident), only voiding. */
class MutationResource extends Resource
{
    protected static ?string $model = Mutation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static ?string $slug = 'mutations';

    protected static ?string $modelLabel = 'mutasi';

    protected static ?string $pluralModelLabel = 'mutasi';

    protected static ?string $navigationLabel = 'Mutasi';

    protected static ?int $navigationSort = 6;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['resident.person', 'toHouseholdUnit', 'recorder']))
            ->columns([
                TextColumn::make('occurred_on')->label('Tanggal')->date('d M Y')->sortable(),
                TextColumn::make('type')->label('Jenis')->badge()->formatStateUsing(fn ($state) => $state->label()),
                TextColumn::make('resident.person.full_name')->label('Warga'),
                TextColumn::make('toHouseholdUnit.label')->label('Rumah tujuan')->formatStateUsing(fn ($state, Mutation $record) => $record->toHouseholdUnit?->displayName() ?? ($record->external_address ?? '-')),
                TextColumn::make('recorder.name')->label('Dicatat oleh'),
                TextColumn::make('voided_at')->label('Dibatalkan')->dateTime('d M Y H:i')->placeholder('-')->description(fn (Mutation $record) => $record->void_reason),
            ])
            ->filters([
                SelectFilter::make('type')->label('Jenis')->options(Options::mutationType()),
                Filter::make('hide_voided')->label('Sembunyikan yang dibatalkan')->default()->query(fn (Builder $query) => $query->whereNull('voided_at')),
            ])
            ->recordActions([
                Action::make('void')->label('Batalkan')->icon('heroicon-o-x-circle')->color('danger')
                    ->visible(fn (Mutation $record) => ! $record->isVoided() && Gate::allows('void', $record))
                    ->modalDescription('Mutasi tidak dihapus, hanya dibatalkan. Ditolak bila ada mutasi setelahnya yang bergantung padanya.')
                    ->schema([Textarea::make('reason')->label('Alasan pembatalan')->required()->minLength(3)])
                    ->action(function (Mutation $record, array $data): void {
                        $actor = Auth::user();
                        assert($actor instanceof User);
                        Domain::run(fn () => (new VoidMutation)->execute($record, (string) $data['reason'], $actor));
                        Notification::make()->success()->title('Mutasi dibatalkan')->send();
                    }),
            ])
            ->defaultSort('occurred_on', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListMutations::route('/')];
    }
}
