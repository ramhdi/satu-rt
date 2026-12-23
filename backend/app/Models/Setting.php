<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** RT identity singleton (row id = 1). Not syncable: devices only read it (spec §6.3). */
class Setting extends Model
{
    public const SINGLETON_ID = 1;

    protected $guarded = [];

    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['go_live_date' => 'date:Y-m-d'];
    }

    public static function current(): self
    {
        return self::query()->firstOrCreate(['id' => self::SINGLETON_ID]);
    }
}
