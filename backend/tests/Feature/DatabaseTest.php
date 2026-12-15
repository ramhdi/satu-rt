<?php

use Illuminate\Support\Facades\DB;

// The design relies on Postgres features (sequences, partial unique indexes, JSONB).
// This guards against silently running on SQLite again.
it('runs on postgres', function () {
    expect(DB::connection()->getDriverName())->toBe('pgsql');
});
