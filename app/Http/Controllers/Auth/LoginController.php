<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditTrail;
use App\Models\User;
use App\Services\DeviceTrust;
use App\Services\EmailLoginCode;
use App\Services\GoogleLogin;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class LoginController extends Controller
{
    public function showLoginForm(Request $request)
    {
        return view('auth.login', [
            'googleEnabled' => GoogleLogin::enabled(),
            'rememberedDevice' => $request->hasCookie(DeviceTrust::COOKIE),
        ]);
    }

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

        $remember = $request->boolean('remember');
        if (Auth::validate([...$credentials, 'status' => 'AKTIF'])) {
            RateLimiter::clear($throttleKey);
            $user = Auth::getLastAttempted();
            $device = $trust->trusted($request, $user);
            if ($device && $remember) {
                $device->forceFill(['last_used_at' => now(), 'ip_address' => $request->ip()])->save();
                Auth::login($user, true);
                $request->session()->regenerate();
                AuditTrail::record('LOGIN', 'AUTH', ['email' => $user->email, 'ingat_saya' => true, 'verifikasi' => 'perangkat diingat']);

                return redirect()->intended(self::homeFor($user));
            }
            if ($device) {
                $trust->forget($request, $user);
            }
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

    public static function homeFor(User $user): string
    {
        return match ($user->role) {
            'OWNER' => route('dashboard.owner'),
            'STAFF_GUDANG' => route('gudang.tugas'),
            default => route('dashboard.gudang'),
        };
    }

    public function logout(Request $request)
    {
        if (Auth::check()) {
            AuditTrail::record('LOGOUT', 'AUTH', ['email' => Auth::user()->email]);
        }
        Auth::logoutCurrentDevice();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function logoutOtherDevices(Request $request)
    {
        $user = $request->user();
        /** @var SessionGuard $guard */
        $guard = Auth::guard();
        $remember = $request->hasCookie($guard->getRecallerName());
        app(DeviceTrust::class)->forgetOthers($request, $user);
        $user->setRememberToken(Str::random(60));
        $user->save();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                ->where('user_id', $user->getAuthIdentifier())
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        Auth::login($user, $remember);

        AuditTrail::record('LOGOUT_OTHER_DEVICES', 'AUTH', ['email' => $user->email]);

        return back()->with('success', 'Semua perangkat lain sudah dikeluarkan. Perangkat ini tetap masuk.');
    }
}
