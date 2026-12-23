<?php

namespace App\Filament\Pages;

use App\Actions\Users\ChangePassword as ChangePasswordAction;
use App\Filament\Support\Domain;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Change your own password. A temporary password (new account, or reset by the head) forces this page
 * before anything else in the panel opens (see EnsurePasswordChanged middleware).
 *
 * @property-read Schema $form
 */
class ChangePassword extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static ?string $navigationLabel = 'Ganti kata sandi';

    protected static ?string $title = 'Ganti kata sandi';

    protected static ?string $slug = 'ganti-kata-sandi';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            TextInput::make('current_password')->label('Kata sandi saat ini')->password()->revealable()->required(),
            TextInput::make('password')->label('Kata sandi baru')->password()->revealable()->required()->minLength(8)->confirmed(),
            TextInput::make('password_confirmation')->label('Ulangi kata sandi baru')->password()->revealable()->required(),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Simpan')->submit('save')])]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $user = Auth::user();
        assert($user instanceof User);

        try {
            Domain::run(fn () => (new ChangePasswordAction)->execute($user, (string) $data['current_password'], (string) $data['password']));
        } catch (Halt) {
            return; // the reason is already shown as a notification
        }

        // The action revokes other sessions' tokens; this web session stays signed in.
        session()->put('password_hash_'.Filament::getAuthGuard(), $user->fresh()?->getAuthPassword());
        $this->form->fill();
        Notification::make()->success()->title('Kata sandi diganti')->send();

        $this->redirect(filament()->getUrl());
    }
}
