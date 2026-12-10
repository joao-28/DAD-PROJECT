<?php

/*
|--------------------------------------------------------------------------
| Cross-Origin Resource Sharing
|--------------------------------------------------------------------------
|
| The API is served from the same origin as the frontend (the ingress routes
| /api to Laravel), so browsers never need a wildcard. Origins are configured
| explicitly through CORS_ALLOWED_ORIGINS; APP_URL is always included.
|
*/

$configured = array_filter(array_map(
    'trim',
    explode(',', (string) env('CORS_ALLOWED_ORIGINS', '')),
));

$origins = array_values(array_unique(array_filter([
    env('APP_URL'),
    ...$configured,
])));

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => $origins,

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
