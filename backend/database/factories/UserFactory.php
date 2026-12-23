<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake('id_ID')->name(),
            'username' => 'u'.fake()->unique()->numerify('########'),
            'email' => null,
            'password' => static::$password ??= Hash::make('password'),
            'role' => UserRole::Secretary,
            'must_change_password' => false,
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function role(UserRole $role): static
    {
        return $this->state(['role' => $role]);
    }

    public function superuser(): static
    {
        return $this->role(UserRole::Superuser);
    }

    public function head(): static
    {
        return $this->role(UserRole::Head);
    }

    public function secretary(): static
    {
        return $this->role(UserRole::Secretary);
    }

    public function treasurer(): static
    {
        return $this->role(UserRole::Treasurer);
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    public function mustChangePassword(): static
    {
        return $this->state(['must_change_password' => true]);
    }
}
