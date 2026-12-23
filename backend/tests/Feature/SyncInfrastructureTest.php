<?php

use App\Models\Concerns\Syncable;
use App\Support\Sync\SyncSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SyncProbe extends Model
{
    use Syncable;

    protected $guarded = [];
}

beforeEach(function () {
    Schema::create('sync_probes', function (Blueprint $table) {
        $table->uuid('id')->primary();
        $table->string('name');
        SyncSchema::columns($table);
    });
    SyncSchema::attachTrigger('sync_probes');
});

it('generates a UUIDv7 key and starts at version 1 with a revision', function () {
    $probe = SyncProbe::create(['name' => 'a']);

    expect($probe->id)->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/')
        ->and($probe->version)->toBe(1)
        ->and($probe->sync_revision)->toBeGreaterThan(0);
});

it('hands out increasing revisions', function () {
    $first = SyncProbe::create(['name' => 'a']);
    $second = SyncProbe::create(['name' => 'b']);

    expect($second->sync_revision)->toBeGreaterThan($first->sync_revision);
});

it('bumps version and revision on update and keeps the model in sync', function () {
    $probe = SyncProbe::create(['name' => 'a']);
    $before = $probe->sync_revision;

    $probe->update(['name' => 'b']);

    expect($probe->version)->toBe(2)
        ->and($probe->sync_revision)->toBeGreaterThan($before)
        ->and($probe->isDirty())->toBeFalse()
        ->and(SyncProbe::find($probe->id)->version)->toBe(2);
});

it('stamps rows changed by bulk updates too', function () {
    $a = SyncProbe::create(['name' => 'a']);
    $b = SyncProbe::create(['name' => 'b']);
    $max = $b->sync_revision;

    SyncProbe::query()->update(['name' => 'x']);

    $rows = SyncProbe::all();
    expect($rows->pluck('version')->all())->each->toBe(2)
        ->and($rows->min('sync_revision'))->toBeGreaterThan($max);
});

it('turns a soft delete into a tombstone with a new revision, and restore into another', function () {
    $probe = SyncProbe::create(['name' => 'a']);
    $created = $probe->sync_revision;

    $probe->delete();
    expect($probe->trashed())->toBeTrue()
        ->and($probe->version)->toBe(2)
        ->and($probe->sync_revision)->toBeGreaterThan($created);

    $tombstone = $probe->sync_revision;
    expect(SyncProbe::withTrashed()->where('sync_revision', '>', $created)->count())->toBe(1);

    $probe->restore();
    expect($probe->version)->toBe(3)
        ->and($probe->sync_revision)->toBeGreaterThan($tombstone);
});

it('shares one revision counter across tables', function () {
    Schema::create('sync_probes_two', function (Blueprint $table) {
        $table->uuid('id')->primary();
        SyncSchema::columns($table);
    });
    SyncSchema::attachTrigger('sync_probes_two');

    $first = SyncProbe::create(['name' => 'a']);
    DB::table('sync_probes_two')->insert(['id' => (string) Str::uuid7()]);
    $second = DB::table('sync_probes_two')->first();

    expect($second->sync_revision)->toBeGreaterThan($first->sync_revision);
});

it('rejects unsafe table names', function () {
    SyncSchema::attachTrigger('probes"; drop table users; --');
})->throws(InvalidArgumentException::class);

it('stores timestamps as the right instant in Asia/Jakarta', function () {
    expect(config('app.timezone'))->toBe('Asia/Jakarta');

    $probe = SyncProbe::create(['name' => 'a']);

    $storedUtc = DB::selectOne(
        "select to_char(created_at at time zone 'UTC', 'YYYY-MM-DD HH24:MI:SS') as t from sync_probes where id = ?",
        [$probe->id],
    )->t;

    // The instant must match "now" regardless of which zone the strings were written in.
    expect(abs(strtotime($storedUtc.' UTC') - time()))->toBeLessThan(5);
});
