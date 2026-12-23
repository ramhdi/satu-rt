<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Postgres-only schema helpers for things Blueprint cannot express: partial unique indexes
 * and CHECK constraints (spec §6.1). Arguments must be literals written in the migration
 * (enforced for static analysis with `literal-string`), never user input.
 */
final class PgSchema
{
    /**
     * Unique index over live rows only, e.g. `uniqueIndex('persons', 'persons_nik_unique', 'nik', 'deleted_at IS NULL AND nik IS NOT NULL')`.
     *
     * @param  literal-string  $table
     * @param  literal-string  $name
     * @param  literal-string  $columns  column list or expression, e.g. `lower(username)`
     * @param  literal-string  $where
     */
    public static function uniqueIndex(string $table, string $name, string $columns, string $where): void
    {
        self::assertIdentifier($table);
        self::assertIdentifier($name);

        DB::unprepared("CREATE UNIQUE INDEX \"{$name}\" ON \"{$table}\" ({$columns}) WHERE {$where}");
    }

    /**
     * @param  literal-string  $table
     * @param  literal-string  $name
     * @param  literal-string  $expression
     */
    public static function check(string $table, string $name, string $expression): void
    {
        self::assertIdentifier($table);
        self::assertIdentifier($name);

        DB::unprepared("ALTER TABLE \"{$table}\" ADD CONSTRAINT \"{$name}\" CHECK ({$expression})");
    }

    /**
     * CHECK that a text column holds one of the given values (NULL passes). The list is frozen
     * in the migration on purpose: a later enum change gets its own migration.
     *
     * @param  literal-string  $table
     * @param  literal-string  $column
     * @param  list<literal-string>  $values
     */
    public static function inList(string $table, string $column, array $values): void
    {
        self::assertIdentifier($column);
        foreach ($values as $value) {
            self::assertIdentifier($value);
        }

        self::check($table, "{$table}_{$column}_check", "\"{$column}\" IN ('".implode("', '", $values)."')");
    }

    private static function assertIdentifier(string $identifier): void
    {
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $identifier) !== 1) {
            throw new InvalidArgumentException("Unsafe identifier: {$identifier}");
        }
    }
}
