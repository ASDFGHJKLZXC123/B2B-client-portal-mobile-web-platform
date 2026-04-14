<?php

return [

    /*
    | Paths where CORS headers are applied.
    */
    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    /*
    | During development, '*' allows any origin (mobile dev tools, Expo Go, etc.).
    | Before production, replace '*' with your actual mobile app origin or remove
    | entirely if the app only talks over native HTTP (not a web view).
    |
    | Example: 'allowed_origins' => [env('FRONTEND_URL', 'https://app.yourco.com')],
    */
    'allowed_origins' => [env('CORS_ALLOWED_ORIGINS', '*')],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Content-Type', 'Authorization', 'X-Requested-With', 'Accept'],

    'exposed_headers' => [],

    'max_age' => 86400, // 24 hours preflight cache

    'supports_credentials' => false,

];
