<?php

return [
    'paystack' => [
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),
        'mode' => env('PAYSTACK_MODE', 'test'),
        'timeout' => (int) env('PAYSTACK_TIMEOUT', 15),
    ],
];
