<?php

namespace App\Filament\Support;

use App\Exceptions\DuplicateRecordException;
use App\Support\Warning;
use Closure;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Validation\ValidationException;

/**
 * Runs an Action for the panel: a domain error (validation, duplicate NIK ...) becomes a persistent
 * notification and halts the form, instead of an error on a field that may not exist.
 */
final class Domain
{
    /**
     * @template T
     *
     * @param  Closure(): T  $action
     * @return T
     */
    public static function run(Closure $action): mixed
    {
        try {
            return $action();
        } catch (ValidationException $e) {
            Notification::make()
                ->danger()
                ->title($e instanceof DuplicateRecordException ? 'Data sudah ada' : 'Tidak dapat disimpan')
                ->body(collect($e->errors())->flatten()->implode("\n"))
                ->persistent()
                ->send();

            throw new Halt;
        }
    }

    /** @param list<Warning> $warnings */
    public static function warn(array $warnings): void
    {
        foreach ($warnings as $warning) {
            Notification::make()->warning()->title($warning->message)->persistent()->send();
        }
    }
}
