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
use Throwable;

/**
 * Kode verifikasi 6 digit lewat email, langkah kedua setelah email + password benar.
 * Orang yang tahu password akun orang lain tetap tidak bisa masuk, karena kodenya
 * hanya dikirim ke Gmail pemilik akun.
 *
 * - Kode berlaku 10 menit, sekali pakai, dan hangus setelah 5 kali salah.
 * - Kode baru membatalkan kode lama.
 * - Kirim ulang dibatasi: sekali per menit dan 5 kali per jam per akun.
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

    /** Verifikasi kode email aktif? (bisa dimatikan sementara lewat LOGIN_EMAIL_OTP=false bila SMTP bermasalah) */
    public static function enabled(): bool
    {
        return (bool) config('auth.login_email_otp', true);
    }

    /**
     * Kirim kode verifikasi ke email user.
     *
     * @return array{0: string, 1: ?int} [hasil, detik tunggu bila dibatasi]
     */
    public function send(User $user): array
    {
        $minuteKey = 'otp-send:' . $user->id;
        $hourKey = 'otp-send-hour:' . $user->id;

        if (RateLimiter::tooManyAttempts($minuteKey, 1)) {
            return [self::THROTTLED, RateLimiter::availableIn($minuteKey)];
        }
        if (RateLimiter::tooManyAttempts($hourKey, self::MAX_SENDS_PER_HOUR)) {
            return [self::THROTTLED, RateLimiter::availableIn($hourKey)];
        }
        RateLimiter::hit($minuteKey, self::RESEND_SECONDS);
        RateLimiter::hit($hourKey, 3600);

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
            RateLimiter::clear($minuteKey);
            Log::error('Kode verifikasi login gagal dikirim: ' . $e->getMessage());
            AuditTrail::record('LOGIN_OTP_FAILED', 'AUTH', ['email' => $user->email, 'alasan' => 'email gagal dikirim (cek pengaturan SMTP)'], null, $user->id);

            return [self::FAILED, null];
        }

        AuditTrail::record('OTP_SENT', 'AUTH', ['email' => $user->email, 'berlaku' => self::TTL_MINUTES . ' menit'], null, $user->id);

        return [self::SENT, null];
    }

    /**
     * Cek kode milik user. Berhasil: kode ditandai terpakai.
     *
     * @return array{0: string, 1: ?string} [hasil, pesan untuk pengguna]
     */
    public function verify(User $user, string $code): array
    {
        $code = preg_replace('/\D/', '', $code);
        $expired = 'Kode salah atau sudah kedaluwarsa. Tekan "Kirim ulang kode" untuk kode baru.';

        $otp = LoginOtp::where('user_id', $user->id)->whereNull('used_at')->where('expires_at', '>', now())->latest('id')->first();

        if (!$otp || $otp->attempts >= self::MAX_ATTEMPTS) {
            return $this->deny($user, 'tidak ada kode yang berlaku', $expired);
        }

        if (strlen($code) !== 6 || !Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');
            $left = self::MAX_ATTEMPTS - $otp->attempts;
            if ($left <= 0) {
                $otp->forceFill(['expires_at' => now()])->save();

                return $this->deny($user, 'kode salah 5 kali, kode dihanguskan',
                    'Kode salah 5 kali, jadi kode ini sudah tidak berlaku. Tekan "Kirim ulang kode" untuk kode baru.');
            }

            return $this->deny($user, 'kode salah', "Kode salah. Sisa {$left} kali percobaan.");
        }

        // Sekali pakai, aman walau dua permintaan datang bersamaan
        if (LoginOtp::whereKey($otp->id)->whereNull('used_at')->update(['used_at' => now()]) !== 1) {
            return $this->deny($user, 'kode sudah dipakai', $expired);
        }

        return [self::OK, null];
    }

    /** "budi.santoso@gmail.com" → "bu***@gmail.com" */
    public static function mask(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, min(2, max(1, mb_strlen($name) - 1))) . '***' . ($domain !== '' ? '@' . $domain : '');
    }

    /** @return array{0: string, 1: string} */
    private function deny(User $user, string $reason, string $message): array
    {
        AuditTrail::record('LOGIN_OTP_FAILED', 'AUTH', ['email' => $user->email, 'alasan' => $reason], null, $user->id);

        return [self::DENIED, $message];
    }
}
