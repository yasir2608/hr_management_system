<?php

/*
|--------------------------------------------------------------------------
| Cross-Origin Resource Sharing (CORS)
|--------------------------------------------------------------------------
|
| The API is called from the browser by the two portals: the company HRMS
| (FRONTEND_URL) and the staff console (ADMIN_URL). Only those origins may
| call it. Sign-in uses bearer tokens, not cookies, so credentials are off.
|
*/

$origin = fn (?string $url): ?string => $url ? rtrim($url, '/') : null;

return [
    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_filter([
        $origin(env('FRONTEND_URL', 'http://localhost:3000')),
        $origin(env('ADMIN_URL', 'http://admin.localhost:3000')),
    ])),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    // Download endpoints name the file in this header; the browser can only read it when it is exposed.
    'exposed_headers' => ['Content-Disposition'],

    'max_age' => 3600,

    'supports_credentials' => false,
];
