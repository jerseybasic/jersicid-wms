<?php

use Illuminate\Database\Schema\Blueprint;
use Laragear\WebAuthn\Models\WebAuthnCredential;

/*
 * Passkey yang didaftarkan pengguna (satu baris per perangkat).
 * ID user berupa UUID, jadi relasinya memakai uuidMorphs.
 */
return WebAuthnCredential::migration()->morphUuid->with(function (Blueprint $table) {
    // Kapan terakhir dipakai masuk, ditampilkan di halaman profil
    $table->timestamp('last_used_at')->nullable();
});
