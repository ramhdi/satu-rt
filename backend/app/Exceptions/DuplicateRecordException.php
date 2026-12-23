<?php

namespace App\Exceptions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * A NIK or KK number that already belongs to another record blocks the save; the caller shows the
 * existing record so the user can correct the number or merge (spec §6.5). It is a
 * ValidationException, so the API answers 422 with the usual `errors`.
 */
final class DuplicateRecordException extends ValidationException
{
    public ?string $existingType = null;

    public ?string $existingId = null;

    public static function of(string $field, string $message, Model $existing): self
    {
        $exception = self::withMessages([$field => $message]);
        $exception->existingType = class_basename($existing);
        $exception->existingId = (string) $existing->getKey();

        return $exception;
    }
}
