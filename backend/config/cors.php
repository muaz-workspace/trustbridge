<?php

/*
| CORS (Cross-Origin Resource Sharing) = a browser-only rule: which OTHER websites may call our API
| from JavaScript and read the answer.
|
| TrustBridge has no browser front-end that calls /api: the API is used by the Android app (which
| ignores CORS), Postman, and Stripe's webhook (server to server). So no website is allowed:
| allowed_origins is empty, and a browser on any other site is refused.
|
| The admin panel (/admin) is not under these paths: it is same-site and protected by its session + CSRF.
| If a web front-end is ever added, list only its exact address in CORS_ALLOWED_ORIGINS (comma separated).
*/

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'DELETE'],

    'allowed_origins' => array_values(array_filter(explode(',', env('CORS_ALLOWED_ORIGINS', '')))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Requested-With'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
