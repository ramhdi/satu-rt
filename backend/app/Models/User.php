<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Models\Concerns\LogsChanges;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * An RT administrator account (spec §3, §6.3). Never deleted, only deactivated; the username
 * stays reserved. Account rules live in App\Actions\Users, not here.
 */
#[Fillable(['name', 'username', 'email', 'phone', 'password', 'role', 'must_change_password', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, LogsChanges, Notifiable;

    /** Mirrors the column defaults, so a just-created model equals its row. */
    protected $attributes = ['must_change_password' => false, 'is_active' => true];

    /** @return list<string> logins and verification are audited as explicit events instead */
    protected function notAudited(): array
    {
        return ['last_login_at', 'email_verified_at'];
    }

    /** The admin panel admits active users only; what they may do inside is up to the policies. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active;
    }

    public function hasRole(UserRole ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /**
     * Usernames are case-insensitive: always stored trimmed and lowercase.
     *
     * @return Attribute<string, string>
     */
    protected function username(): Attribute
    {
        return Attribute::make(set: static fn (string $value): string => strtolower(trim($value)));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'must_change_password' => 'boolean',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }
}
