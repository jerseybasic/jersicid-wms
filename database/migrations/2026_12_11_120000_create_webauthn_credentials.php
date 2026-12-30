<?php

use Illuminate\Database\Schema\Blueprint;
use Laragear\WebAuthn\Models\WebAuthnCredential;


return WebAuthnCredential::migration()->morphUuid->with(function (Blueprint $table) {
    $table->timestamp('last_used_at')->nullable();
});
