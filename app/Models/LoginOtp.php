<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kode masuk 6 digit lewat email (lihat App\Services\EmailLoginCode) */
class LoginOtp extends Model
{
    protected $fillable = ['user_id', 'code_hash', 'attempts', 'expires_at', 'used_at', 'ip_address'];

    protected $hidden = ['code_hash'];

    protected $casts = [
        'attempts' => 'integer',
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
