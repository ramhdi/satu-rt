<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// Feature tests boot the app and use the dedicated Postgres test database (satu_rt_test).
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');
