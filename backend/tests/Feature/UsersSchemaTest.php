<?php

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function usersRejected(Closure $statement): void
{
    try {
        DB::transaction($statement);
    } catch (QueryException) {
        expect(true)->toBeTrue();

        return;
    }

    throw new RuntimeException('Expected the database to reject this statement.');
}

it('drops the email password reset table and keeps sessions', function () {
    expect(Schema::hasTable('password_reset_tokens'))->toBeFalse()
        ->and(Schema::hasTable('sessions'))->toBeTrue();
});

it('lets users exist without an email, many times, but not with a duplicate one', function () {
    User::factory()->count(2)->create(['email' => null]);
    User::factory()->create(['email' => 'a@example.test']);

    usersRejected(fn () => User::factory()->create(['email' => 'a@example.test']));
    expect(User::whereNull('email')->count())->toBe(2);
});

it('keeps usernames unique case-insensitively, even for inactive users', function () {
    User::factory()->inactive()->create(['username' => 'budi']);

    usersRejected(fn () => User::factory()->create(['username' => 'budi']));
    // The index is on lower(username), so it holds even if the format CHECK were relaxed.
    expect(DB::selectOne("select indexdef from pg_indexes where indexname = 'users_username_unique'")->indexdef)
        ->toContain('lower((username)::text)');
});

it('lowercases and trims usernames in the model', function () {
    $user = User::factory()->create(['username' => '  Siti.Aminah ']);

    expect($user->username)->toBe('siti.aminah');
});

it('rejects malformed usernames and unknown roles at the database', function (string $column, string $value) {
    $user = User::factory()->create();

    usersRejected(fn () => DB::table('users')->where('id', $user->id)->update([$column => $value]));
})->with([
    ['username', 'UPPER'],
    ['username', 'ab'],
    ['username', 'has space'],
    ['username', 'a-dash'],
    ['username', 'abcdefghijklmnopqrstuvwxyz0123456789'],
    ['role', 'admin'],
]);

it('allows only one active head, but inactive ones do not count', function () {
    User::factory()->head()->create();

    usersRejected(fn () => User::factory()->head()->create());

    User::factory()->head()->inactive()->create();
    expect(User::where('role', 'head')->count())->toBe(2);
});
