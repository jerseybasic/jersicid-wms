<?php

/*
 * Passkey (sidik jari, Face ID, PIN HP) lewat paket laragear/webauthn.
 *
 * Passkey hanya jalan di HTTPS (kecuali http://localhost untuk mencoba di komputer sendiri),
 * dan terikat ke domain: passkey yang dibuat di wms.jersic.id hanya berlaku di wms.jersic.id.
 */
return [

    'relying_party' => [
        // Nama yang tampil di jendela sidik jari HP/laptop
        'name' => env('WEBAUTHN_NAME', 'JERSIC WMS'),
        // Kosongkan: otomatis memakai domain dari APP_URL
        'id' => env('WEBAUTHN_ID') ?: null,
    ],

    // Kosongkan: hanya domain dari APP_URL. Untuk lebih dari satu alamat, pisahkan dengan koma.
    'origins' => env('WEBAUTHN_ORIGINS') ?: null,

    'challenge' => [
        'bytes' => 16,
        // Detik untuk menyentuh sidik jari sebelum permintaan kedaluwarsa
        'timeout' => 120,
        'key' => '_webauthn',
    ],
];
