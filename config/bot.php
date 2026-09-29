<?php

return [
    'token' => env('MAX_BOT_TOKEN', ''),
    'webhook_secret' => env('MAX_WEBHOOK_SECRET', ''),
    'webhook_url' => env('MAX_WEBHOOK_URL', ''),
    'college_base_url' => rtrim(env('COLLEGE_BASE_URL', 'http://rasp.irkbmk.ru'), '/'),
    'api_base_url' => rtrim(env('MAX_API_BASE_URL', 'https://platform-api2.max.ru'), '/'),
    'timezone' => env('TIMEZONE', 'Asia/Irkutsk'),
    'mailing_time' => env('MAILING_TIME', '19:00'),
    'check_interval_minutes' => (int)env('CHECK_INTERVAL_MINUTES', 15),
    'rate_limit_delay_ms' => (int)env('RATE_LIMIT_DELAY_MS', 100),
    'dry_run' => filter_var(env('DRY_RUN', false), FILTER_VALIDATE_BOOLEAN),
    'admin_username' => env('ADMIN_USERNAME', 'admin'),
    'admin_password' => env('ADMIN_PASSWORD', 'admin123'),
];
