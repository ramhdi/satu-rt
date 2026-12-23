<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Global change counter used by mobile sync (spec §8).
 *
 * Every insert/update (including soft deletes, which are updates) on a table that attaches
 * `sync_row_stamp` gets the next value of one shared sequence in `sync_revision`, and its
 * `version` is incremented. Doing this in the database covers bulk updates and raw queries.
 *
 * Known limitation: a sequence value is taken at write time, not commit time, so a slow
 * transaction can commit a lower revision after a faster one. With one RT and a handful of
 * writers this is negligible; the pull endpoint can re-read a small overlap window if needed.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Idempotent: `migrate:fresh` drops tables but not sequences or functions.
        DB::unprepared('CREATE SEQUENCE IF NOT EXISTS sync_revision_seq');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION sync_row_stamp() RETURNS trigger AS $$
            BEGIN
                NEW.sync_revision := nextval('sync_revision_seq');
                IF TG_OP = 'INSERT' THEN
                    NEW.version := 1;
                ELSE
                    NEW.version := OLD.version + 1;
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP FUNCTION IF EXISTS sync_row_stamp()');
        DB::unprepared('DROP SEQUENCE IF EXISTS sync_revision_seq');
    }
};
