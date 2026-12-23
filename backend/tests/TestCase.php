<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // RefreshDatabase wipes the schema: never let that happen to a non-test database.
        $database = (string) config('database.connections.'.config('database.default').'.database');
        if (! str_ends_with($database, '_test') || ! $this->app->environment('testing')) {
            throw new RuntimeException("Refusing to run tests against database '{$database}' (env: {$this->app->environment()}).");
        }
    }
}
