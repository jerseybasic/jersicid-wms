<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditTrail;
use App\Models\User;
use App\Services\DeviceTrust;
use App\Services\EmailLoginCode;
use App\Services\GoogleLogin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class LoginController extends Controller
{
    /**
     * Tampilkan halaman login
     */
    public function showLoginForm(Request $request)
    {
        return view('auth.login', [
            'googleEnabled' => GoogleLogin::enabled(),
            // Perangkat yang pernah dicentang "Ingat saya": kotaknya sudah tercentang
            'rememberedDevice' => $request->hasCookie(DeviceTrust::COOKIE),
        ]);
    }

    /**
     * Proses login
     */
    public function login(Request $request, EmailLoginCode $codes, DeviceTrust $trust)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        $throttleKey = Str::transliterate(Str::lower($request->input('email')) . '|' . $request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()->withErrors([
                'email' => "Terlalu banyak percobaan login. Coba lagi dalam {$seconds} detik.",
            ])->onlyInput('email');
        }

        // Hanya user berstatus AKTIF yang boleh login
        $remember = $request->boolean('remember');
        if (Auth::validate([...$credentials, 'status' => 'AKTIF'])) {
            RateLimiter::clear($throttleKey);
            $user = Auth::getLastAttempted();

            // "Ingat saya" dicentang di perangkat yang sudah diingat: tanpa kode verifikasi
            $device = $trust->trusted($request, $user);
            if ($device && $remember) {
                $device->forceFill(['last_used_at' => now(), 'ip_address' => $request->ip()])->save();
                Auth::login($user, true);
                $request->session()->regenerate();
                AuditTrail::record('LOGIN', 'AUTH', ['email' => $user->email, 'ingat_saya' => true, 'verifikasi' => 'perangkat diingat']);

                return redirect()->intended(self::homeFor($user));
            }
            // "Ingat saya" dimatikan: perangkat ini dilupakan, kode diminta lagi
            if ($device) {
                $trust->forget($request, $user);
            }

            // Password benar: kirim kode ke email akun. Akun baru terbuka setelah kodenya diketik.
            if (EmailLoginCode::enabled()) {
                return LoginVerificationController::start($request, $user, $remember, $codes);
            }

            Auth::login($user, $remember);
            $request->session()->regenerate();
            AuditTrail::record('LOGIN', 'AUTH', ['email' => $user->email, 'ingat_saya' => $remember]);

            return redirect()->intended(self::homeFor($user));
        }

        RateLimiter::hit($throttleKey, 60);
        AuditTrail::record('LOGIN_FAILED', 'AUTH', ['email' => Str::limit((string) $request->input('email'), 100, '')]);

        return back()->withErrors([
            'email' => 'Email atau password salah, atau akun belum aktif.',
        ])->onlyInput('email');
    }

    /** Halaman pertama setelah login, sesuai role */
    public static function homeFor(User $user): string
    {
        return match ($user->role) {
            'OWNER' => route('dashboard.owner'),
            // Staf gudang langsung ke Tugas: Picking, Packing, Serah Terima
            'STAFF_GUDANG' => route('gudang.tugas'),
            default => route('dashboard.gudang'),
        };
    }

    /**
     * Proses logout
     */
    public function logout(Request $request)
    {
        if (Auth::check()) {
            AuditTrail::record('LOGOUT', 'AUTH', ['email' => Auth::user()->email]);
        }
        // Hanya perangkat ini: "Tetap masuk" di HP/laptop lain tidak ikut keluar.
        // Untuk mengeluarkan semua perangkat lain, pakai tombol di halaman Profil.
        Auth::logoutCurrentDevice();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * Keluarkan semua perangkat lain (mis. HP hilang): cookie "Tetap masuk" lama tidak berlaku
     * dan sesi lain dihapus. Perangkat ini tetap masuk.
     */
    public function logoutOtherDevices(Request $request)
    {
        $user = $request->user();
        $remember = $request->hasCookie(Auth::guard()->getRecallerName());

        // Perangkat lain yang diingat harus memakai kode verifikasi lagi
        app(DeviceTrust::class)->forgetOthers($request, $user);

        // Token baru membuat semua cookie "Ingat saya" lama tidak berlaku
        $user->setRememberToken(Str::random(60));
        $user->save();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                ->where('user_id', $user->getAuthIdentifier())
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        // Pasang ulang cookie untuk perangkat ini dengan token baru
        Auth::login($user, $remember);

        AuditTrail::record('LOGOUT_OTHER_DEVICES', 'AUTH', ['email' => $user->email]);

        return back()->with('success', 'Semua perangkat lain sudah dikeluarkan. Perangkat ini tetap masuk.');
    }
}
