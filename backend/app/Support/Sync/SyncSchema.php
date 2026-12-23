<?php

namespace App\Support\Sync;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Schema helpers for "syncable" tables (spec §6.1).
 *
 * In a create-table migration:
 *
 *     Schema::create('persons', function (Blueprint $table) {
 *         $table->uuid('id')->primary();
 *         // ... columns ...
 *         SyncSchema::columns($table);
 *     });
 *     SyncSchema::attachTrigger('persons');
 */
final class SyncSchema
{
    /** Adds timestamps, `version`, `sync_revision` and `deleted_at`. */
    public static function columns(Blueprint $table): void
    {
        $table->timestampsTz();
        $table->unsignedInteger('version')->default(1);
        $table->unsignedBigInteger('sync_revision')->default(0)->index();
        $table->softDeletesTz();
    }

    /** Stamps `sync_revision` and `version` on every insert/update of the table. */
    public static function attachTrigger(string $table): void
    {
        $table = self::safeName($table);
        $sql = "CREATE TRIGGER {$table}_sync_stamp BEFORE INSERT OR UPDATE ON \"{$table}\" "
            .'FOR EACH ROW EXECUTE FUNCTION sync_row_stamp()';

        DB::unprepared($sql); // @phpstan-ignore argument.type (table name validated by safeName)
    }

    public static function dropTrigger(string $table): void
    {
        $table = self::safeName($table);
        $sql = "DROP TRIGGER IF EXISTS {$table}_sync_stamp ON \"{$table}\"";

        DB::unprepared($sql); // @phpstan-ignore argument.type (table name validated by safeName)
    }

    private static function safeName(string $table): string
    {
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $table) !== 1) {
            throw new InvalidArgumentException("Unsafe table name: {$table}");
        }

        return $table;
    }
}
