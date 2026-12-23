<?php

namespace App\Console\Commands;

use App\Actions\Users\CreateUser;
use App\Enums\UserRole;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class CreateSuperuser extends Command
{
    protected $signature = 'satu-rt:create-superuser {username : Login name (lowercase letters, digits, . or _)} {--name= : Display name}';

    protected $description = 'Create a superuser ("Admin Sistem"): the first account, which sets up the RT and creates the head';

    public function handle(CreateUser $createUser): int
    {
        $name = $this->option('name');
        $name = is_string($name) && $name !== '' ? $name : (string) $this->ask('Nama lengkap', 'Admin Sistem');
        $password = (string) $this->secret('Kata sandi (min. 8 karakter)');

        if ($password !== (string) $this->secret('Ulangi kata sandi')) {
            $this->error('Kata sandi tidak sama.');

            return self::FAILURE;
        }

        try {
            $user = $createUser->execute([
                'name' => $name,
                'username' => (string) $this->argument('username'),
                'password' => $password,
                'role' => UserRole::Superuser->value,
                'must_change_password' => false, // the person who runs this chose the password themselves
            ]);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->error($message);
                }
            }

            return self::FAILURE;
        }

        $this->info("Superuser '{$user->username}' dibuat. Masuk lalu buat akun Ketua RT dan isi data RT.");

        return self::SUCCESS;
    }
}
