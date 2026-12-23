<?php

use App\Support\PgSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Singleton (id = 1). Not syncable: devices only read it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->smallInteger('id')->primary();
            $table->string('rt_number')->nullable();
            $table->string('rw_number')->nullable();
            $table->string('village')->nullable();
            $table->string('district')->nullable();
            $table->string('city')->nullable();
            $table->string('province')->nullable();
            $table->string('postal_code')->nullable();
            $table->string('rt_head_name')->nullable();
            $table->string('rw_head_name')->nullable();
            $table->date('go_live_date')->nullable();
            $table->string('timezone')->default('Asia/Jakarta');
            $table->timestampsTz();
        });

        PgSchema::check('settings', 'settings_singleton_check', 'id = 1');
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
