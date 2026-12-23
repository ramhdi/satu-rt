<?php

it('runs against the dedicated test database, never the dev one', function () {
    expect(app()->environment())->toBe('testing')
        ->and(DB::connection()->getDatabaseName())->toBe('satu_rt_test');
});
