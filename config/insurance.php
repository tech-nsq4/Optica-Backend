<?php

return [
    'driver' => env('INSURANCE_GATEWAY', 'fake'),

    'gateway_url' => env('INSURANCE_GATEWAY_URL', env('OPTICAL_GATEWAY_URL')),

    'gateway_token' => env('INSURANCE_GATEWAY_TOKEN', env('OPTICAL_GATEWAY_TOKEN')),

    'webhook_secret' => env('INSURANCE_WEBHOOK_SECRET'),

    'timeout' => (int) env('INSURANCE_GATEWAY_TIMEOUT', 20),
];
