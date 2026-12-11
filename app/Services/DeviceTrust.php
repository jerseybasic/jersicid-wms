<?php

namespace App\Services;

use App\Models\TrustedDevice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * "Ingat saya": perangkat yang sudah lolos verifikasi kode email dan dicentang "Ingat saya"
 * tidak diminta kode lagi saat login dengan password. Dicabut bila:
 * - login di perangkat itu tanpa mencentang "Ingat saya",
 * - tombol "Keluarkan perangkat lain" di Profil (perangkat lain),
 * - akun dinonaktifkan (login ditolak sejak awal).
 *
 * Cookie berisi token acak (dienkripsi Laravel); database hanya menyimpan hash-nya.
 */
class DeviceTrust
{
    public const COOKIE = 'wms_device';

    /** Lama cookie dalam menit. Browser membatasi cookie paling lama sekitar 400 hari. */
    public static function minutes(): int
    {
        return (int) config('auth.guards.web.remember', 576000);
    }

    /** Perangkat ini sudah diingat untuk user ini? */
    public function trusted(Request $request, User $user): ?TrustedDevice
    {
        $token = (string) $request->cookie(self::COOKIE);
        if ($token === '') {
            return null;
        }

        return TrustedDevice::where('user_id', $user->id)->where('token_hash', hash('sha256', $token))->first();
    }

    /** Ingat perangkat ini (dipanggil setelah kode verifikasi benar dan "Ingat saya" dicentang) */
    public function trust(Request $request, User $user): void
    {
        $this->forget($request, $user);

        $token = Str::random(64);
        TrustedDevice::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'name' => PasskeyName::fromUserAgent((string) $request->userAgent()),
            'ip_address' => $request->ip(),
            'last_used_at' => now(),
        ]);

        Cookie::queue(Cookie::make(self::COOKIE, $token, self::minutes(), null, null, null, true, false, 'lax'));
    }

    /** Lupakan perangkat ini untuk user ini (dicentang "Ingat saya" dimatikan) */
    public function forget(Request $request, User $user): void
    {
        if ($device = $this->trusted($request, $user)) {
            $device->delete();
            Cookie::queue(Cookie::forget(self::COOKIE));
        }
    }

    /** Lupakan semua perangkat user selain perangkat ini */
    public function forgetOthers(Request $request, User $user): int
    {
        $current = $this->trusted($request, $user);

        return TrustedDevice::where('user_id', $user->id)
            ->when($current, fn ($q) => $q->whereKeyNot($current->id))
            ->delete();
    }
}
