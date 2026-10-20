<?php

return [
    'login_failures' => [
        'threshold' => (int) env('ADMIN_ALERT_LOGIN_FAILURES', 10),
        'minutes' => (int) env('ADMIN_ALERT_LOGIN_WINDOW_MINUTES', 60),
    ],
    'import_failures' => [
        'threshold' => (int) env('ADMIN_ALERT_IMPORT_FAILURES', 5),
        'hours' => (int) env('ADMIN_ALERT_IMPORT_WINDOW_HOURS', 24),
    ],
    'webhook_failures' => [
        'threshold' => (int) env('ADMIN_ALERT_WEBHOOK_FAILURES', 3),
        'hours' => (int) env('ADMIN_ALERT_WEBHOOK_WINDOW_HOURS', 24),
    ],
    'ocr_spend' => [
        'multiplier' => (float) env('ADMIN_ALERT_OCR_SPEND_MULTIPLIER', 2.5),
        'minimum_usd' => (float) env('ADMIN_ALERT_OCR_SPEND_MINIMUM_USD', 5),
    ],
];
