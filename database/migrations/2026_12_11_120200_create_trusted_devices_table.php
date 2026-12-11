<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Perangkat yang dicentang "Ingat saya": login dengan password di perangkat ini
 * tidak diminta kode verifikasi email lagi. Token disimpan dalam bentuk hash.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trusted_devices', function (Blueprint $table) {
            $table->id();
            $table->uuid('user_id')->index();
            $table->string('token_hash', 64)->unique();
            $table->string('name', 100)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trusted_devices');
    }
};
