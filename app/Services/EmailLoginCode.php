<?php

namespace App\Services;

use App\Mail\LoginCodeMail;
use App\Models\AuditTrail;
use App\Models\LoginOtp;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

/**
 * Masuk dengan kode 6 digit yang dikirim ke email: cadangan bila HP ganti, passkey hilang,
 * atau lupa password.
 *
 * - Hanya akun AKTIF yang dikirimi kode. Pendaftar yang masih menunggu persetujuan tidak.
 * - Kode berlaku 10 menit, sekali pakai, dan hangus setelah 5 kali salah.
 * - Kode baru membatalkan kode lama.
 * - Pengiriman dibatasi: sekali per menit dan 5 kali per jam untuk satu email.
 * - Jawaban "kode sudah dikirim" sama untuk email terdaftar maupun tidak, supaya orang luar
 *   tidak bisa menebak email siapa saja yang terdaftar.
 */
class EmailLoginCode
{
    public const TTL_MINUTES = 10;
    public const MAX_ATTEMPTS = 5;
    public const RESEND_SECONDS = 60;
    public const MAX_SENDS_PER_HOUR = 5;

    /** Hasil kirim */
    public const SENT = 'SENT';
    public const THROTTLED = 'THROTTLED';
    public const FAILED = 'FAILED';

    /** Hasil cek kode */
    public const OK = 'OK';
    public const DENIED = 'DENIED';

    /**
     * Kirim kode ke email bila akunnya aktif.
     *
     * @return array{0: string, 1: ?int} [hasil, detik tunggu bila dibatasi]
     */
    public function send(string $email): array
    {
        $email = self::normalize($email);
        $minuteKey = 'otp-send:' . sha1($email);
        $hourKey = 'otp-send-hour:' . sha1($email);

        // Batas berlaku sama untuk email terdaftar maupun tidak
        if (RateLimiter::tooManyAttempts($minuteKey, 1)) {
            return [self::THROTTLED, RateLimiter::availableIn($minuteKey)];
        }
        if (RateLimiter::tooManyAttempts($hourKey, self::MAX_SENDS_PER_HOUR)) {
            return [self::THROTTLED, RateLimiter::availableIn($hourKey)];
        }
        RateLimiter::hit($minuteKey, self::RESEND_SECONDS);
        RateLimiter::hit($hourKey, 3600);

        $user = self::activeUser($email);
        if (!$user) {
            AuditTrail::record('LOGIN_OTP_FAILED', 'AUTH', [
                'email' => Str::limit($email, 100, '') ?: '-',
                'alasan' => 'minta kode untuk email yang tidak terdaftar atau tidak aktif',
            ], null, self::anyUserId($email));

            return [self::SENT, null];
        }

        // Kode lama yang belum dipakai langsung tidak berlaku
        LoginOtp::where('user_id', $user->id)->whereNull('used_at')->where('expires_at', '>', now())
            ->update(['expires_at' => now()]);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $otp = LoginOtp::create([
            'user_id' => $user->id,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'ip_address' => request()->ip(),
        ]);

        try {
            Mail::to($user->email)->send(new LoginCodeMail($user, $code, self::TTL_MINUTES));
        } catch (Throwable $e) {
            $otp->delete();
            Log::error('Kode masuk email gagal dikirim: ' . $e->getMessage());
            AuditTrail::record('LOGIN_OTP_FAILED', 'AUTH', ['email' => $user->email, 'alasan' => 'email gagal dikirim (cek pengaturan SMTP)'], null, $user->id);

            return [self::FAILED, null];
        }

        AuditTrail::record('OTP_SENT', 'AUTH', ['email' => $user->email, 'berlaku' => self::TTL_MINUTES . ' menit'], null, $user->id);

        return [self::SENT, null];
    }

    /**
     * Cek kode. Berhasil: kode ditandai terpakai dan user dikembalikan.
     *
     * @return array{0: string, 1: ?User, 2: ?string} [hasil, user, pesan untuk pengguna]
     */
    public function verify(string $email, string $code): array
    {
        $email = self::normalize($email);
        $code = preg_replace('/\D/', '', $code);
        $expired = 'Kode salah atau sudah kedaluwarsa. Tekan "Kirim ulang kode" untuk kode baru.';

        $user = self::activeUser($email);
        $otp = $user
            ? LoginOtp::where('user_id', $user->id)->whereNull('used_at')->where('expires_at', '>', now())->latest('id')->first()
            : null;

        if (!$otp || $otp->attempts >= self::MAX_ATTEMPTS) {
            return $this->deny($email, $user, 'tidak ada kode yang berlaku', $expired);
        }

        if (strlen($code) !== 6 || !Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');
            $left = self::MAX_ATTEMPTS - $otp->attempts;
            if ($left <= 0) {
                $otp->forceFill(['expires_at' => now()])->save();

                return $this->deny($email, $user, 'kode salah 5 kali, kode dihanguskan',
                    'Kode salah 5 kali, jadi kode ini sudah tidak berlaku. Tekan "Kirim ulang kode" untuk kode baru.');
            }

            return $this->deny($email, $user, 'kode salah', "Kode salah. Sisa {$left} kali percobaan.");
        }

        // Sekali pakai, aman walau dua permintaan datang bersamaan
        $claimed = LoginOtp::whereKey($otp->id)->whereNull('used_at')->update(['used_at' => now()]);
        if ($claimed !== 1) {
            return $this->deny($email, $user, 'kode sudah dipakai', $expired);
        }

        return [self::OK, $user, null];
    }

    /** "budi.santoso@gmail.com" → "bu***@gmail.com" */
    public static function mask(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, min(2, max(1, mb_strlen($name) - 1))) . '***' . ($domain !== '' ? '@' . $domain : '');
    }

    public static function normalize(string $email): string
    {
        return Str::lower(trim($email));
    }

    private static function activeUser(string $email): ?User
    {
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        return User::whereRaw('LOWER(email) = ?', [$email])->where('status', 'AKTIF')->first();
    }

    /** Untuk Riwayat Aktivitas: akun dengan email itu (bila ada), walau tidak aktif */
    private static function anyUserId(string $email): ?string
    {
        return $email === '' ? null : User::whereRaw('LOWER(email) = ?', [$email])->value('id');
    }

    /** @return array{0: string, 1: null, 2: string} */
    private function deny(string $email, ?User $user, string $reason, string $message): array
    {
        AuditTrail::record('LOGIN_OTP_FAILED', 'AUTH', [
            'email' => Str::limit($email, 100, '') ?: '-',
            'alasan' => $reason,
        ], null, $user?->id ?? self::anyUserId($email));

        return [self::DENIED, null, $message];
    }
}
