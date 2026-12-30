<?php

return [
    'relying_party' => [
        'name' => env('WEBAUTHN_NAME', 'JERSIC WMS'),
        'id' => env('WEBAUTHN_ID') ?: null,
    ],

    'origins' => env('WEBAUTHN_ORIGINS') ?: null,

    'challenge' => [
        'bytes' => 16,
        'timeout' => 120,
        'key' => '_webauthn',
    ],
];
