<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Perangkat "Ingat saya" (lihat App\Services\DeviceTrust) */
class TrustedDevice extends Model
{
    protected $fillable = ['user_id', 'token_hash', 'name', 'ip_address', 'last_used_at'];

    protected $hidden = ['token_hash'];

    protected $casts = ['last_used_at' => 'datetime'];
}
