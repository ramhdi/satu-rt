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
        Schema::create('family_card_members', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('family_card_id')->constrained('family_cards');
            $table->foreignUuid('person_id')->constrained('persons');
            // Official SHDK values: government code table, so no CHECK.
            $table->string('relationship')->nullable();
            $table->smallInteger('sequence')->nullable();
            $table->date('joined_on')->nullable();
            $table->date('left_on')->nullable();
            $table->string('leave_reason')->nullable();
            SyncSchema::columns($table);

            $table->index('family_card_id');
            $table->index('person_id');
        });

        SyncSchema::attachTrigger('family_card_members');
        PgSchema::inList('family_card_members', 'leave_reason', ['death', 'marriage', 'divorce', 'moved', 'split', 'correction', 'other']);
        PgSchema::check('family_card_members', 'family_card_members_dates_check',
            'left_on IS NULL OR joined_on IS NULL OR left_on >= joined_on');
        PgSchema::check('family_card_members', 'family_card_members_leave_reason_requires_left_on_check',
            'leave_reason IS NULL OR left_on IS NOT NULL');
        // A person is a current member of at most one card.
        PgSchema::uniqueIndex('family_card_members', 'family_card_members_one_open_per_person', 'person_id', 'deleted_at IS NULL AND left_on IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('family_card_members');
    }
};
