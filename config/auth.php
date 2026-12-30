<?php

use App\Models\User;

return [
    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
            'remember' => (int) env('AUTH_REMEMBER_MINUTES', 576000),
        ],
    ],

    'providers' => [
        'users' => [
            'driver' => 'eloquent-webauthn',
            'model' => env('AUTH_MODEL', User::class),
            'password_fallback' => true,
        ],
    ],

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'login_email_otp' => env('LOGIN_EMAIL_OTP', true),

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),
];
