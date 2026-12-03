<?php

// Laravel's CORS middleware covers the developer API only (any origin: it is called with API keys,
// server to server or from customers' own sites). /api/public/* (marketing site forms) has its own
// strict allowlist in App\Http\Middleware\PublicApiCors.
return [
    'paths' => ['api/v1/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    'allowed_origins' => ['*'],
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
