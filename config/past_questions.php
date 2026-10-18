<?php

return [
    'default_provider' => env('PAST_QUESTION_DEFAULT_PROVIDER', 'aloc'),
    'import_enabled' => (bool) env('PAST_QUESTION_IMPORT_ENABLED', false),
    'timeout' => (int) env('PAST_QUESTION_HTTP_TIMEOUT', 12),
    'connect_timeout' => (int) env('PAST_QUESTION_CONNECT_TIMEOUT', 4),

    'providers' => [
        'aloc' => [
            'adapter' => App\Providers\PastQuestions\AlocAdapter::class,
            'name' => env('ALOC_SOURCE_NAME', 'ALOC Station'),
            'enabled' => (bool) env('ALOC_ENABLED', false),
            'base_url' => env('ALOC_BASE_URL', 'https://dev.aloc.com.ng/api/v1'),
            'api_key' => env('ALOC_API_KEY'),
            'attribution' => env('ALOC_ATTRIBUTION', 'Powered by ALOC API'),
        ],
    ],
];
