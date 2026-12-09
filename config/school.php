<?php

return [

    /*
    |--------------------------------------------------------------------------
    | First Super Admin (database seeder)
    |--------------------------------------------------------------------------
    |
    | Read by SuperAdminSeeder. Local and testing environments fall back to
    | documented development credentials; elsewhere both values must be set.
    |
    */

    'seed_admin' => [
        'email' => env('SEED_ADMIN_EMAIL'),
        'password' => env('SEED_ADMIN_PASSWORD'),
    ],

];
