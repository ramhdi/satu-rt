<?php

use App\Support\PgSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/* A family card has at most one current head of family (spec §6.2). */
return new class extends Migration
{
    public function up(): void
    {
        PgSchema::uniqueIndex('family_card_members', 'family_card_members_one_open_head', 'family_card_id',
            "deleted_at IS NULL AND left_on IS NULL AND relationship = 'head'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS family_card_members_one_open_head');
    }
};
