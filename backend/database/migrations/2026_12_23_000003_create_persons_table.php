<?php

use App\Support\PgSchema;
use App\Support\Sync\SyncSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Document facts (spec §6.2). Enum columns that mirror government code tables (sex, religion,
 * blood type, marital status, education, nationality) deliberately have NO CHECK constraint:
 * a government change must never need a migration. They are validated by PHP enums.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('persons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('nik', 16)->nullable();
            $table->string('full_name');
            $table->string('birth_place')->nullable();
            $table->date('birth_date')->nullable();
            $table->string('sex');
            $table->string('religion')->nullable();
            $table->string('belief_organization')->nullable();
            $table->string('blood_type')->nullable();
            $table->string('marital_status')->nullable();
            $table->date('marital_status_date')->nullable();
            $table->string('education')->nullable();
            $table->string('occupation')->nullable();
            $table->string('nationality')->default('wni');
            $table->string('passport_number')->nullable();
            $table->string('kitap_number')->nullable();
            $table->string('birth_certificate_number')->nullable();
            $table->string('father_name')->nullable();
            $table->string('mother_name')->nullable();
            $table->string('id_card_address')->nullable();
            $table->jsonb('field_sources')->default(DB::raw("'{}'::jsonb"));
            SyncSchema::columns($table);

            // Matching a scan without NIK uses name + birth date (spec §6.4).
            $table->index(['birth_date', 'full_name']);
        });

        SyncSchema::attachTrigger('persons');
        // char(16) would silently pad a short value, so insist on exactly 16 digits.
        PgSchema::check('persons', 'persons_nik_format_check', "nik ~ '^[0-9]{16}$'");
        PgSchema::uniqueIndex('persons', 'persons_nik_unique', 'nik', 'deleted_at IS NULL AND nik IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('persons');
    }
};
