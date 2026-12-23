<?php

use App\Support\PgSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Turns Laravel's default users table into the RT accounts table (spec §6.3):
 * login by username, a role, deactivation instead of deletion, optional email.
 * The email-based password reset table is dropped: resets are done by an authorised
 * user or the server operator (spec §3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change(); // unique stays: Postgres allows many NULLs
            $table->string('username')->nullable()->after('name');
            $table->string('phone')->nullable()->after('email');
            $table->string('role')->default('secretary')->after('password');
            $table->boolean('must_change_password')->default(false)->after('role');
            $table->boolean('is_active')->default(true)->after('must_change_password');
            $table->timestampTz('last_login_at')->nullable()->after('is_active');
        });

        // Only relevant for a database that already holds users (development): give them a login.
        DB::statement("UPDATE users SET username = 'user' || id WHERE username IS NULL");
        DB::statement('ALTER TABLE users ALTER COLUMN username SET NOT NULL');
        DB::statement('ALTER TABLE users ALTER COLUMN role DROP DEFAULT');

        PgSchema::inList('users', 'role', ['superuser', 'head', 'secretary', 'treasurer']);
        PgSchema::check('users', 'users_username_format_check', "username ~ '^[a-z0-9._]{3,32}$'");
        // Usernames stay reserved after deactivation, so this is deliberately not a partial index.
        PgSchema::uniqueIndex('users', 'users_username_unique', 'lower(username)', 'true');
        PgSchema::uniqueIndex('users', 'users_one_active_head', 'role', "role = 'head' AND is_active");

        Schema::dropIfExists('password_reset_tokens');
    }

    public function down(): void
    {
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        DB::statement('DROP INDEX IF EXISTS users_one_active_head');
        DB::statement('DROP INDEX IF EXISTS users_username_unique');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['username', 'phone', 'role', 'must_change_password', 'is_active', 'last_login_at']);
        });
    }
};
