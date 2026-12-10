<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditTrail;
use App\Models\User;
use App\Services\GoogleLogin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class LoginController extends Controller
{
    /**
     * Tampilkan halaman login
     */
    public function showLoginForm()
    {
        return view('auth.login', ['googleEnabled' => GoogleLogin::enabled()]);
    }

    /**
     * Proses login
     */
    public function login(Request $request)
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
        if (Auth::attempt([...$credentials, 'status' => 'AKTIF'], $request->boolean('remember'))) {
            RateLimiter::clear($throttleKey);
            $request->session()->regenerate();

            $user = Auth::user();
            AuditTrail::record('LOGIN', 'AUTH', ['email' => $user->email]);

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
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
