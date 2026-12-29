<?php

// Fixed technical limits. Business rules live in App\Domain\Settings\Settings.
return [
    // Address of the website, for links in emails.
    'site_url' => env('SITE_URL', 'http://localhost:3000'),

    'otp' => [
        'minutes' => 5,
        'attempts' => 5,
        'resend_seconds' => 45,
        'per_hour' => 3,
    ],

    'login' => [
        'attempts' => 5,
        'lock_minutes' => 15,
    ],

    'temporary_password_hours' => 24,

    'documents' => [
        'image_kb' => 10 * 1024,
        'video_kb' => 25 * 1024,
        'link_minutes' => 5,
    ],

    // Addresses of proxies in front of the API, separated by commas.
    'trusted_proxies' => env('TRUSTED_PROXIES', '127.0.0.1,::1'),

    'payments' => [
        // "test" shows a page of our own instead of a gateway, and is refused in production.
        'driver' => env('PAYMENTS_DRIVER', 'test'),
        'order_hours' => 48,
    ],

    'video' => [
        // "test" opens the live room without picture and sound.
        'driver' => env('VIDEO_DRIVER', 'test'),
    ],

    'sms' => [
        // "log" writes messages to a file and is refused in production.
        'driver' => env('SMS_DRIVER', 'log'),
        'log_file' => env('SMS_LOG_FILE', 'sms.log'),
    ],
];
