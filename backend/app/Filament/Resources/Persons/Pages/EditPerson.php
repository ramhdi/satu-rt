<?php

namespace App\Filament\Resources\Persons\Pages;

use App\Actions\Persons\DeletePerson;
use App\Actions\Persons\MergePersons;
use App\Actions\Persons\SavePerson;
use App\Filament\Resources\Persons\PersonResource;
use App\Filament\Support\Domain;
use App\Models\Person;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

class EditPerson extends EditRecord
{
    protected static string $resource = PersonResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('merge')
                ->label('Gabungkan data ganda')
                ->icon('heroicon-o-arrows-pointing-in')
                ->color('warning')
                ->visible(fn () => Gate::allows('merge', Person::class))
                ->schema([
                    Select::make('duplicate_id')->label('Data ganda yang digabungkan ke orang ini')->required()->searchable()
                        ->getSearchResultsUsing(fn (string $search) => Person::query()->whereKeyNot($this->person()->getKey())
                            ->whereRaw('lower(full_name) like ?', ['%'.mb_strtolower($search).'%'])->limit(20)->pluck('full_name', 'id')->all())
                        ->getOptionLabelUsing(fn ($value) => Person::query()->whereKey($value)->value('full_name')),
                    CheckboxList::make('take')->label('Ambil dari data ganda (menggantikan isi orang ini)')
                        ->options(['nik' => 'NIK', 'full_name' => 'Nama', 'birth_date' => 'Tanggal lahir', 'birth_place' => 'Tempat lahir', 'occupation' => 'Pekerjaan', 'id_card_address' => 'Alamat KTP'])
                        ->helperText('Kolom yang kosong di sini selalu diisi dari data ganda.'),
                ])
                ->modalDescription('Data ganda dihapus; warga, keanggotaan KK, dan dokumen dipindahkan ke orang ini.')
                ->requiresConfirmation()
                ->action(function (array $data): void {
                    $duplicate = Person::query()->whereKey($data['duplicate_id'])->firstOrFail();
                    Domain::run(fn () => (new MergePersons)->execute($this->person(), $duplicate, $data['take'] ?? []));
                    Notification::make()->success()->title('Data digabungkan')->send();
                    $this->refreshFormData(array_keys($this->person()->getAttributes()));
                }),
            DeleteAction::make()->using(fn (Person $record) => Domain::run(fn () => (new DeletePerson)->execute($record))),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        assert($record instanceof Person);
        $result = Domain::run(fn () => (new SavePerson)->execute($data, $record));
        Domain::warn($result->warnings);

        return $result->model;
    }

    private function person(): Person
    {
        assert($this->record instanceof Person);

        return $this->record;
    }
}
