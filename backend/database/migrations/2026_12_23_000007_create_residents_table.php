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
        Schema::create('residents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('person_id')->constrained('persons');
            $table->string('legal_address');
            $table->string('living_arrangement');
            $table->string('stay_reason')->nullable();
            $table->date('expected_until')->nullable();
            $table->foreignUuid('household_unit_id')->nullable()->constrained('household_units');
            $table->boolean('lives_here')->default(true);
            // Derived from mutations by Actions, never edited directly.
            $table->string('status')->default('active');
            $table->string('phone')->nullable();
            $table->text('notes')->nullable();
            SyncSchema::columns($table);

            $table->index('household_unit_id');
            $table->index('status');
        });

        SyncSchema::attachTrigger('residents');
        PgSchema::inList('residents', 'legal_address', ['in_rt', 'elsewhere']);
        PgSchema::inList('residents', 'living_arrangement', ['own_home', 'rented_house', 'boarding', 'with_relatives', 'other']);
        PgSchema::inList('residents', 'stay_reason', ['study', 'work', 'family', 'other']);
        PgSchema::inList('residents', 'status', ['active', 'moved_out', 'deceased']);
        // Someone whose legal address is elsewhere is only a resident because they live here.
        PgSchema::check('residents', 'residents_elsewhere_lives_here_check', "legal_address = 'in_rt' OR lives_here");
        PgSchema::uniqueIndex('residents', 'residents_person_unique', 'person_id', 'deleted_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('residents');
    }
};
