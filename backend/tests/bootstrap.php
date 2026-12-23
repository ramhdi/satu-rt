<?php

/*
 * Test bootstrap. The compose container exports DB_DATABASE=satu_rt and APP_ENV=local, and
 * Laravel reads $_SERVER before getenv()/$_ENV, while PHPUnit's <env force="true"> does not
 * overwrite an existing $_SERVER entry. Without this file the suite silently ran against the
 * dev database (RefreshDatabase = migrate:fresh = wiped dev data). Set every source here.
 */
$testEnv = [
    'APP_ENV' => 'testing',
    'DB_CONNECTION' => 'pgsql',
    'DB_DATABASE' => 'satu_rt_test',
    'DB_URL' => '',
];

foreach ($testEnv as $key => $value) {
    putenv("{$key}={$value}");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

require __DIR__.'/../vendor/autoload.php';
