<?php

return [
    /*
    | Device tokens expire after this many days of inactivity (sliding: every authenticated
    | request pushes the expiry forward). Spec §11.
    */
    'token_ttl_days' => (int) env('SATU_RT_TOKEN_TTL_DAYS', 90),

    /*
    | `db:seed` in the local environment also loads about 300 fake residents with history
    | (database/seeders/FakeDataSeeder.php). Set SEED_FAKE_DATA=false for an empty database.
    */
    'seed_fake_data' => filter_var(env('SEED_FAKE_DATA', true), FILTER_VALIDATE_BOOLEAN),
];
