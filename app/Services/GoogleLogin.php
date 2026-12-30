<?php

namespace App\Services;

use App\Models\AuditTrail;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as GoogleUser;

class GoogleLogin
{
    public const OK = 'OK';
    public const REGISTERED = 'REGISTERED';
    public const DENIED = 'DENIED';
    public static function enabled(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public static function redirectUrl(): string
    {
        return config('services.google.redirect') ?: route('auth.google.callback');
    }

    public function resolve(GoogleUser $google): array
    {
        $raw = method_exists($google, 'getRaw') ? $google->getRaw() : [];
        $googleId = (string) $google->getId();
        $email = Str::lower(trim((string) $google->getEmail()));

        if ($googleId === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->deny($email, 'tanpa email', 'Akun Google tidak mengirim alamat email. Coba akun Google lain.');
        }

        if (($raw['email_verified'] ?? false) !== true && ($raw['email_verified'] ?? null) !== 'true') {
            return $this->deny($email, 'email belum terverifikasi', 'Email Google Anda belum terverifikasi. Verifikasi dulu di akun Google, lalu coba lagi.');
        }

        $user = User::withTrashed()->where('google_id', $googleId)->first()
            ?? User::withTrashed()->whereRaw('LOWER(email) = ?', [$email])->first();

        if (!$user) {
            return [self::REGISTERED, $this->register($google, $googleId, $email), null];
        }

        if ($user->trashed()) {
            return $this->deny($email, 'akun sudah dihapus', 'Akun dengan email ini sudah dihapus. Hubungi Owner.');
        }

        if ($user->google_id && $user->google_id !== $googleId) {
            return $this->deny($email, 'tertaut ke akun Google lain', 'Akun ini sudah tertaut ke akun Google lain. Hubungi Owner.');
        }

        return match ($user->status) {
            'AKTIF' => [self::OK, $this->link($user, $googleId), null],
            'MENUNGGU' => $this->deny($email, 'masih menunggu persetujuan', 'Pendaftaran Anda masih menunggu persetujuan Owner. Coba lagi setelah disetujui.', $user),
            'DITOLAK' => $this->deny($email, 'pendaftaran ditolak', 'Pendaftaran Anda ditolak. Hubungi Owner bila ini keliru.', $user),
            default => $this->deny($email, 'akun nonaktif', 'Akun Anda tidak aktif. Hubungi Owner.', $user),
        };
    }

    private function link(User $user, string $googleId): User
    {
        if (!$user->google_id) {
            $user->forceFill(['google_id' => $googleId])->save();
        }

        return $user;
    }

    private function register(GoogleUser $google, string $googleId, string $email): User
    {
        $user = User::create([
            'name' => self::cleanName((string) $google->getName(), $email),
            'email' => $email,
            'password' => Hash::make(Str::random(64)),
            'role' => 'STAFF_GUDANG',
            'workspace_default' => 'GUDANG',
            'status' => 'MENUNGGU',
        ]);
        $user->forceFill(['google_id' => $googleId, 'email_verified_at' => now()])->save();

        AuditTrail::record('REGISTER_GOOGLE', 'AUTH', ['name' => $user->name, 'email' => $email], null, $user->id);

        return $user;
    }

    private function deny(string $email, string $reason, string $message, ?User $user = null): array
    {
        AuditTrail::record('LOGIN_GOOGLE_FAILED', 'AUTH', [
            'email' => Str::limit($email, 100, '') ?: '-',
            'alasan' => $reason,
        ], null, $user?->id);

        return [self::DENIED, null, $message];
    }

    public static function cleanName(string $name, string $email): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-zA-Z\s]/', ' ', Str::ascii($name))));
        if ($clean === '') {
            $clean = trim(preg_replace('/\s+/', ' ', preg_replace('/[^a-zA-Z]/', ' ', Str::before($email, '@'))));
        }

        return Str::limit($clean ?: 'Pengguna Google', 100, '');
    }
}
