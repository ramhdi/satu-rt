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
        Schema::create('household_units', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('address');
            $table->string('label')->nullable();
            $table->string('owner_name')->nullable();
            $table->string('owner_phone')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->text('notes')->nullable();
            SyncSchema::columns($table);
        });

        SyncSchema::attachTrigger('household_units');
        PgSchema::check('household_units', 'household_units_coordinates_check',
            '(latitude IS NULL) = (longitude IS NULL) AND (latitude IS NULL OR (latitude BETWEEN -90 AND 90 AND longitude BETWEEN -180 AND 180))');
    }

    public function down(): void
    {
        Schema::dropIfExists('household_units');
    }
};
