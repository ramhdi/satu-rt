<?php

use App\Support\PgSchema;
use App\Support\Sync\SyncSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('family_cards', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->char('family_card_number', 16)->nullable();
            $table->string('head_name');
            $table->foreignUuid('head_person_id')->nullable()->constrained('persons');
            $table->string('address');
            $table->string('rt')->nullable();
            $table->string('rw')->nullable();
            $table->string('village')->nullable();
            $table->string('district')->nullable();
            $table->string('city')->nullable();
            $table->string('province')->nullable();
            $table->string('postal_code')->nullable();
            $table->date('issued_on')->nullable();
            $table->boolean('is_partial')->default(false);
            SyncSchema::columns($table);

            $table->index('head_person_id');
        });

        SyncSchema::attachTrigger('family_cards');
        PgSchema::check('family_cards', 'family_cards_number_format_check', "family_card_number ~ '^[0-9]{16}$'");
        PgSchema::uniqueIndex('family_cards', 'family_cards_number_unique', 'family_card_number', 'deleted_at IS NULL AND family_card_number IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('family_cards');
    }
};
