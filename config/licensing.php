<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Offline module licensing
    |--------------------------------------------------------------------------
    |
    | Modules are unlocked with a signed activation key issued by the central
    | business portal. Verification is fully offline: this installation only
    | needs the public half of the signing key. The private key never ships
    | inside the container and is only used by the portal (or by the local
    | license:issue helper in non-production environments).
    |
    */

    'enabled' => (bool) env('LICENSING_ENABLED', true),

    'public_key' => env('LICENSE_PUBLIC_KEY'),

    'key_id' => env('LICENSE_KEY_ID', 'primary'),

    'private_key' => env('LICENSE_PRIVATE_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Clock safety
    |--------------------------------------------------------------------------
    |
    | Offline expiry checks can be defeated by moving the server clock
    | backwards. We persist the last time the installation was seen and refuse
    | to trust a license when time moves backwards beyond this tolerance.
    |
    */

    'clock_skew_seconds' => (int) env('LICENSE_CLOCK_SKEW', 300),

    'clock_rollback_tolerance_seconds' => (int) env('LICENSE_CLOCK_ROLLBACK_TOLERANCE', 86400),

];
