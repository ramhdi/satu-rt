<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Behaviour shared by every synced model (spec §6.1): UUIDv7 primary key, soft deletes
 * (tombstones) and the `version` / `sync_revision` columns that the database trigger
 * maintains (see SyncSchema).
 *
 * @property int $version set by the database trigger, never in PHP
 * @property int $sync_revision
 */
trait Syncable
{
    use HasUuids;
    use LogsChanges; // every synced record is audited (spec §6.3)
    use SoftDeletes;

    public function initializeSyncable(): void
    {
        $this->mergeCasts(['version' => 'integer', 'sync_revision' => 'integer']);

        // Every other attribute is mass-assignable (validation lives in Actions); the sync
        // columns belong to the database trigger and must never be set from input.
        $this->guarded = array_values(array_unique([
            ...array_filter($this->guarded, static fn (string $attribute): bool => $attribute !== '*'),
            'version',
            'sync_revision',
        ]));
    }

    protected static function bootSyncable(): void
    {
        // The trigger assigns these values, so read them back to keep the in-memory model honest.
        $refresh = static function (Model $model): void {
            $row = $model->newQueryWithoutScopes()->toBase()
                ->where($model->getKeyName(), $model->getKey())
                ->first(['version', 'sync_revision']);

            if ($row !== null) {
                $model->forceFill(['version' => $row->version, 'sync_revision' => $row->sync_revision]);
                $model->syncOriginalAttributes(['version', 'sync_revision']);
            }
        };

        static::saved($refresh);
        static::deleted($refresh); // also fired by a soft delete
        static::restored($refresh);
    }
}
