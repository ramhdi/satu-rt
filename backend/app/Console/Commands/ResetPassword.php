<?php

namespace App\Console\Commands;

use App\Actions\Users\ResetPassword as ResetPasswordAction;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class ResetPassword extends Command
{
    protected $signature = 'satu-rt:reset-password {username}';

    protected $description = 'Set a temporary password (shown once) and log the user out everywhere; they must change it at next login';

    public function handle(ResetPasswordAction $reset): int
    {
        $user = User::query()->where('username', strtolower((string) $this->argument('username')))->first();

        if ($user === null) {
            $this->error('Pengguna tidak ditemukan.');

            return self::FAILURE;
        }

        try {
            $temporary = $reset->execute($user);
        } catch (ValidationException $e) {
            $this->error(collect($e->errors())->flatten()->implode(' '));

            return self::FAILURE;
        }

        $this->info("Kata sandi sementara untuk '{$user->username}': {$temporary}");
        $this->line('Tampil sekali saja. Pengguna wajib menggantinya saat masuk berikutnya.');

        return self::SUCCESS;
    }
}
