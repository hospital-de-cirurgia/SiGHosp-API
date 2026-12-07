<?php

$origins = array_values(array_filter(array_map(
    trim(...),
    explode(',', (string) env('FRONTEND_URL', 'http://localhost:5173,http://127.0.0.1:5173')),
)));

return [

    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => $origins,

    // Expo web / celular na LAN (Metro em :8081) e túneis (ngrok).
    'allowed_origins_patterns' => env('APP_ENV', 'production') === 'local' ? [
        '#^https?://localhost(:\d+)?$#',
        '#^https?://127\.0\.0\.1(:\d+)?$#',
        '#^https?://192\.168\.\d{1,3}\.\d{1,3}(:\d+)?$#',
        '#^https?://10\.\d{1,3}\.\d{1,3}\.\d{1,3}(:\d+)?$#',
        '#^https?://([a-z0-9-]+\.)?ngrok(-free)?\.(app|io|dev)$#i',
        '#^https?://[a-z0-9-]+\.loca\.lt$#i',
        '#^https?://[a-z0-9-]+\.trycloudflare\.com$#i',
    ] : [],

    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Requested-With'],

    'exposed_headers' => ['Content-Disposition', 'Retry-After'],

    'max_age' => 0,

    'supports_credentials' => false,

];
