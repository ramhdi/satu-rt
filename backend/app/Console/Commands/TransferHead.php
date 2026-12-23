<?php

namespace App\Console\Commands;

use App\Actions\Users\TransferHead as TransferHeadAction;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class TransferHead extends Command
{
    protected $signature = 'satu-rt:transfer-head {username : The new head (an active secretary or treasurer)} {--deactivate-old : Deactivate the outgoing head instead of making them secretary}';

    protected $description = 'Hand the Ketua RT role over to another user';

    public function handle(TransferHeadAction $transfer): int
    {
        $user = User::query()->where('username', strtolower((string) $this->argument('username')))->first();

        if ($user === null) {
            $this->error('Pengguna tidak ditemukan.');

            return self::FAILURE;
        }

        try {
            $transfer->execute($user, (bool) $this->option('deactivate-old'));
        } catch (ValidationException $e) {
            $this->error(collect($e->errors())->flatten()->implode(' '));

            return self::FAILURE;
        }

        $this->info("'{$user->username}' sekarang Ketua RT.");

        return self::SUCCESS;
    }
}
