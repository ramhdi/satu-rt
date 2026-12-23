<?php

namespace App\Filament\Resources\Users;

use App\Actions\Users\DeactivateUser;
use App\Actions\Users\ReactivateUser;
use App\Actions\Users\ResetPassword;
use App\Actions\Users\TransferHead;
use App\Enums\UserRole;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Support\Domain;
use App\Filament\Support\Options;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/** Accounts (spec §3): head manages secretary and treasurer, superuser everyone. Never deleted, only deactivated. */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    protected static ?string $slug = 'users';

    protected static ?string $modelLabel = 'pengguna';

    protected static ?string $pluralModelLabel = 'pengguna';

    protected static ?string $navigationLabel = 'Pengguna';

    protected static ?int $navigationSort = 90;

    public static function canViewAny(): bool
    {
        return Gate::allows('viewAny', User::class);
    }

    /** The policy's create() needs a role; the form checks it per role. */
    public static function canCreate(): bool
    {
        return Gate::allows('viewAny', User::class);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $actor = Auth::user();

        return parent::getEloquentQuery()->when(
            $actor instanceof User && ! $actor->hasRole(UserRole::Superuser),
            fn (Builder $query) => $query->where(fn (Builder $q) => $q->whereKey($actor?->getKey())->orWhereIn('role', [UserRole::Secretary->value, UserRole::Treasurer->value])),
        );
    }

    /** @return array<string, string> */
    public static function assignableRoles(): array
    {
        $actor = Auth::user();

        return array_filter(Options::role(), fn (string $role) => $actor instanceof User && Gate::forUser($actor)->allows('create', [User::class, UserRole::from($role)]), ARRAY_FILTER_USE_KEY);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nama')->required()->maxLength(150),
            TextInput::make('username')->label('Nama pengguna')->required()->maxLength(32)->disabledOn('edit')->helperText('Huruf kecil, angka, titik dan garis bawah. Tidak bisa diubah.'),
            Select::make('role')->label('Peran')->options(fn () => self::assignableRoles())->required(),
            TextInput::make('email')->label('Email (opsional)')->email(),
            TextInput::make('phone')->label('Telepon')->tel(),
            TextInput::make('password')->label('Kata sandi sementara')->password()->revealable()->required()->minLength(8)->visibleOn('create')
                ->helperText('Orangnya wajib menggantinya saat masuk pertama kali.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable(),
                TextColumn::make('username')->label('Nama pengguna')->searchable(),
                TextColumn::make('role')->label('Peran')->badge()->formatStateUsing(fn ($state) => Options::role()[$state->value] ?? $state->value),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
                TextColumn::make('last_login_at')->label('Terakhir masuk')->dateTime('d M Y H:i')->placeholder('-'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('deactivate')->label('Nonaktifkan')->color('danger')->icon('heroicon-o-no-symbol')
                    ->visible(fn (User $record) => $record->is_active && Gate::allows('deactivate', $record))
                    ->requiresConfirmation()->modalDescription('Orang ini keluar dari semua perangkat. Akun tidak dihapus.')
                    ->action(fn (User $record) => Domain::run(fn () => (new DeactivateUser)->execute($record))),
                Action::make('reactivate')->label('Aktifkan lagi')->icon('heroicon-o-check-circle')
                    ->visible(fn (User $record) => ! $record->is_active && Gate::allows('update', $record))
                    ->action(fn (User $record) => Domain::run(fn () => (new ReactivateUser)->execute($record))),
                Action::make('reset')->label('Reset kata sandi')->icon('heroicon-o-key')
                    ->visible(fn (User $record) => Gate::allows('resetPassword', $record))
                    ->requiresConfirmation()->modalDescription('Dibuat kata sandi sementara yang ditampilkan sekali. Orang ini keluar dari semua perangkat.')
                    ->action(function (User $record): void {
                        $temporary = Domain::run(fn () => (new ResetPassword)->execute($record));
                        Notification::make()->success()->title('Kata sandi sementara')->body($temporary)->persistent()->send();
                    }),
                Action::make('transferHead')->label('Jadikan Ketua RT')->icon('heroicon-o-star')->color('warning')
                    ->visible(fn (User $record) => Gate::allows('transfer-head') && $record->is_active && $record->role->isHeadManageable())
                    ->requiresConfirmation()->modalDescription('Ketua RT saat ini menjadi sekretaris.')
                    ->action(fn (User $record) => Domain::run(fn () => (new TransferHead)->execute($record))),
            ])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
