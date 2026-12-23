<?php

use App\Support\PgSchema;
use App\Support\Sync\SyncSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Append-only: a mistake is voided (voided_*), never edited or deleted. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mutations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->foreignUuid('resident_id')->constrained('residents');
            $table->date('occurred_on');
            $table->foreignUuid('from_household_unit_id')->nullable()->constrained('household_units');
            $table->foreignUuid('to_household_unit_id')->nullable()->constrained('household_units');
            $table->string('external_address')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestampTz('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users');
            $table->text('void_reason')->nullable();
            SyncSchema::columns($table);

            $table->index(['resident_id', 'occurred_on']);
            $table->index(['type', 'occurred_on']);
        });

        SyncSchema::attachTrigger('mutations');
        PgSchema::inList('mutations', 'type', ['initial', 'birth', 'death', 'move_in', 'move_out', 'move_within']);
        PgSchema::check('mutations', 'mutations_void_consistency_check',
            '(voided_at IS NULL) = (voided_by IS NULL) AND (void_reason IS NULL OR voided_at IS NOT NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('mutations');
    }
};
