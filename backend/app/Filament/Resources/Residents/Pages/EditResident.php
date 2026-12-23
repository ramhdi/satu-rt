<?php

namespace App\Filament\Resources\Residents\Pages;

use App\Actions\Mutations\RecordMutation;
use App\Actions\Residents\DeleteResident;
use App\Actions\Residents\UpdateResident;
use App\Filament\Resources\Residents\ResidentResource;
use App\Filament\Support\Domain;
use App\Filament\Support\Options;
use App\Models\HouseholdUnit;
use App\Models\Mutation;
use App\Models\Resident;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class EditResident extends EditRecord
{
    protected static string $resource = ResidentResource::class;

    public function getTitle(): string
    {
        return $this->resident()->person->full_name ?? 'Warga';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('mutation')->label('Catat mutasi')->icon('heroicon-o-arrows-right-left')
                ->visible(fn () => Gate::allows('create', Mutation::class))
                ->schema([
                    Select::make('type')->label('Jenis')->options(array_diff_key(Options::mutationType(), ['initial' => 1]))->required(),
                    DatePicker::make('occurred_on')->label('Tanggal kejadian')->required()->maxDate(now()),
                    Select::make('to_household_unit_id')->label('Rumah tujuan (pindah masuk / pindah rumah)')->searchable()
                        ->getSearchResultsUsing(fn (string $search) => HouseholdUnit::query()->whereRaw('lower(address) like ?', ['%'.mb_strtolower($search).'%'])->orWhereRaw('lower(label) like ?', ['%'.mb_strtolower($search).'%'])->limit(20)->get()->mapWithKeys(fn (HouseholdUnit $u) => [$u->id => $u->displayName()])->all())
                        ->getOptionLabelUsing(fn ($value) => HouseholdUnit::query()->whereKey($value)->first()?->displayName()),
                    TextInput::make('external_address')->label('Alamat asal / tujuan di luar RT'),
                    Textarea::make('notes')->label('Catatan'),
                ])
                ->action(function (array $data): void {
                    $actor = Auth::user();
                    assert($actor instanceof User);
                    Domain::run(fn () => (new RecordMutation)->execute($this->resident(), array_filter($data, fn ($v) => $v !== null && $v !== ''), $actor));
                    Notification::make()->success()->title('Mutasi dicatat')->send();
                    $this->refreshFormData(['status', 'household_unit_id']);
                }),
            DeleteAction::make()->label('Hapus (salah input)')
                ->schema([Textarea::make('reason')->label('Alasan penghapusan')->required()->minLength(3)])
                ->using(fn (Resident $record, array $data) => Domain::run(fn () => (new DeleteResident)->execute($record, (string) $data['reason']))),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        assert($record instanceof Resident);

        // Status and house come from mutations; person never changes.
        return Domain::run(fn () => (new UpdateResident)->execute($record, array_intersect_key($data, array_flip([
            'legal_address', 'living_arrangement', 'stay_reason', 'expected_until', 'lives_here', 'phone', 'notes',
        ]))));
    }

    private function resident(): Resident
    {
        assert($this->record instanceof Resident);

        return $this->record;
    }
}
