<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Contracts\Activity;

/**
 * Explicit audit events that are not a plain model change (spec §6.3): logins, password resets,
 * head transfers, device revocations, document applications, report exports.
 *
 * Model changes (create/update/delete) are logged automatically by the LogsChanges trait.
 * The causer is the authenticated user; pass $causer when the actor is not signed in yet (login).
 */
final class Audit
{
    /**
     * @param  array<string, mixed>  $properties  never put secrets, scan images or OCR text here
     */
    public static function record(string $event, string $description, ?Model $subject = null, array $properties = [], ?Model $causer = null): ?Activity
    {
        $logger = activity('audit')->event($event);

        if ($subject !== null) {
            $logger->performedOn($subject);
        }

        if ($causer !== null) {
            $logger->causedBy($causer);
        }

        return $logger->withProperties($properties)->log($description);
    }
}
