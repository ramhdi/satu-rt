<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Local development only. In production the first account is created with
     * `php artisan satu-rt:create-superuser`, which then creates the others.
     */
    public function run(): void
    {
        if (! app()->isLocal()) {
            return;
        }

        // One account per role, all with the password "password".
        $accounts = [
            ['admin', 'Dev Superuser', UserRole::Superuser, 'admin@satu-rt.test'],
            ['ketua', 'Dev Ketua RT', UserRole::Head, null],
            ['sekretaris', 'Dev Sekretaris', UserRole::Secretary, null],
            ['bendahara', 'Dev Bendahara', UserRole::Treasurer, null],
        ];

        foreach ($accounts as [$username, $name, $role, $email]) {
            User::query()->updateOrCreate(
                ['username' => $username],
                ['name' => $name, 'role' => $role, 'email' => $email, 'password' => 'password', 'is_active' => true, 'must_change_password' => false],
            );
        }

        // Fake residents, houses and history (about 300 people). Skip with SEED_FAKE_DATA=false.
        if (config('satu-rt.seed_fake_data')) {
            $this->call(FakeDataSeeder::class);
        }
    }
}
