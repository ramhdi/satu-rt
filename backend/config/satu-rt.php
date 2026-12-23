<?php

return [
    /*
    | Device tokens expire after this many days of inactivity (sliding: every authenticated
    | request pushes the expiry forward). Spec §11.
    */
    'token_ttl_days' => (int) env('SATU_RT_TOKEN_TTL_DAYS', 90),
];
