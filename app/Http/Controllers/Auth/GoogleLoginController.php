<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditTrail;
use App\Services\GoogleLogin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Throwable;

class GoogleLoginController extends Controller
{
    public function redirect(Request $request)
    {
        if (!GoogleLogin::enabled()) {
            return $this->backToLogin('Login dengan Google belum diaktifkan. Gunakan email dan password.');
        }

        $request->session()->put('login_remember', $request->boolean('remember'));

        return $this->driver()->with(['prompt' => 'select_account'])->redirect();
    }

    public function callback(Request $request, GoogleLogin $googleLogin)
    {
        if (!GoogleLogin::enabled()) {
            return $this->backToLogin('Login dengan Google belum diaktifkan. Gunakan email dan password.');
        }
        if ($request->filled('error')) {
            return $this->backToLogin('Login dengan Google dibatalkan.');
        }

        try {
            $google = $this->driver()->user();
        } catch (Throwable $e) {
            Log::warning('Login Google gagal: ' . $e->getMessage());

            return $this->backToLogin('Login dengan Google gagal. Silakan coba lagi.');
        }

        [$result, $user, $message] = $googleLogin->resolve($google);

        if ($result === GoogleLogin::REGISTERED) {
            return redirect()->route('login')->with('success',
                "Pendaftaran {$user->email} sudah diterima dan menunggu persetujuan Owner. Anda bisa masuk setelah disetujui.");
        }

        if ($result !== GoogleLogin::OK) {
            return $this->backToLogin($message);
        }

        $remember = (bool) $request->session()->pull('login_remember', false);
        Auth::login($user, $remember);
        $request->session()->regenerate();
        AuditTrail::record('LOGIN_GOOGLE', 'AUTH', ['email' => $user->email, 'ingat_saya' => $remember]);

        return redirect()->intended(LoginController::homeFor($user));
    }

    /** @return GoogleProvider */
    private function driver()
    {
        /** @var GoogleProvider $provider */
        $provider = Socialite::driver('google');

        return $provider->redirectUrl(GoogleLogin::redirectUrl());
    }

    private function backToLogin(string $message)
    {
        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
