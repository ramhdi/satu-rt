<?php

namespace App\Filament\Pages;

use App\Actions\Settings\UpdateSettings;
use App\Filament\Support\Domain;
use App\Models\Setting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

/**
 * RT identity (spec §6.3): everyone reads it, head and superuser edit it.
 *
 * @property-read Schema $form
 */
class SettingsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $navigationLabel = 'Pengaturan RT';

    protected static ?string $title = 'Pengaturan RT';

    protected static ?string $slug = 'pengaturan';

    protected static ?int $navigationSort = 99;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(Setting::current()->only(['rt_number', 'rw_number', 'village', 'district', 'city', 'province', 'postal_code', 'rt_head_name', 'rw_head_name', 'go_live_date']));
    }

    public function canEdit(): bool
    {
        return Gate::allows('update', Setting::current());
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->disabled(! $this->canEdit())->components([
            TextInput::make('rt_number')->label('RT'),
            TextInput::make('rw_number')->label('RW'),
            TextInput::make('village')->label('Desa/Kelurahan'),
            TextInput::make('district')->label('Kecamatan'),
            TextInput::make('city')->label('Kabupaten/Kota'),
            TextInput::make('province')->label('Provinsi'),
            TextInput::make('postal_code')->label('Kode pos'),
            TextInput::make('rt_head_name')->label('Nama Ketua RT'),
            TextInput::make('rw_head_name')->label('Nama Ketua RW'),
            DatePicker::make('go_live_date')->label('Tanggal mulai pemakaian')->helperText('Penduduk sampai tanggal ini adalah data awal. Tidak bisa diubah setelah ada mutasi.'),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make($this->canEdit() ? [Action::make('save')->label('Simpan')->submit('save')] : [])]),
        ]);
    }

    public function save(): void
    {
        abort_unless($this->canEdit(), 403);

        try {
            Domain::run(fn () => (new UpdateSettings)->execute($this->form->getState()));
        } catch (Halt) {
            return;
        }
        Notification::make()->success()->title('Pengaturan disimpan')->send();
    }
}
