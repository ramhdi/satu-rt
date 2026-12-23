<?php

namespace App\Models\Concerns;

use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Audit trail for a model: one activity row per create / update / delete / restore with the
 * before and after values of the attributes that really changed (spec §6.3).
 *
 * Bookkeeping that changes on every write is not logged, and neither are secrets. A model can
 * skip more attributes by overriding notAudited().
 */
trait LogsChanges
{
    use LogsActivity;

    /** Never audited, on any model. */
    private const ALWAYS_SKIPPED = ['updated_at', 'version', 'sync_revision', 'password', 'remember_token'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName(Str::snake(class_basename($this)))
            ->logAll()
            ->logExcept([...self::ALWAYS_SKIPPED, ...$this->notAudited()])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /** @return list<string> */
    protected function notAudited(): array
    {
        return [];
    }
}
