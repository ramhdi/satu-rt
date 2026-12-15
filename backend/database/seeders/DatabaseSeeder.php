<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Local development only. Production accounts are created by the RT head / artisan command.
     */
    public function run(): void
    {
        if (! app()->isLocal()) {
            return;
        }

        // Placeholder dev login for /admin (replaced by the real users table in P1).
        User::query()->updateOrCreate(
            ['email' => 'admin@satu-rt.test'],
            ['name' => 'Dev Admin', 'password' => 'password'],
        );
    }
}
