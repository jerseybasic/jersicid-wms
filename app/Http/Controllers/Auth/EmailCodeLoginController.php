<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditTrail;
use App\Services\EmailLoginCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Masuk dengan kode 6 digit yang dikirim ke email (cadangan bila HP ganti atau lupa password).
 * Alurnya: isi email → kode dikirim → ketik kode → masuk.
 */
class EmailCodeLoginController extends Controller
{
    private const SESSION_EMAIL = 'otp_login_email';
    private const SESSION_REMEMBER = 'otp_login_remember';

    /** Langkah 1: isi email */
    public function create(Request $request)
    {
        return view('auth.email-code', [
            'step' => 'email',
            'email' => old('email', $request->query('email', session(self::SESSION_EMAIL))),
            'remember' => (bool) session(self::SESSION_REMEMBER, false),
        ]);
    }

    /** Kirim (atau kirim ulang) kode */
    public function send(Request $request, EmailLoginCode $codes)
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak benar.',
        ]);

        $email = EmailLoginCode::normalize($data['email']);
        [$result, $wait] = $codes->send($email);

        session([self::SESSION_EMAIL => $email, self::SESSION_REMEMBER => $request->boolean('remember')]);

        return match ($result) {
            EmailLoginCode::THROTTLED => redirect()->route('login.email-code.verify')
                ->withErrors(['code' => "Kode baru bisa diminta lagi dalam {$wait} detik. Pakai kode terakhir yang sudah masuk ke email."]),
            EmailLoginCode::FAILED => redirect()->route('login.email-code')->withInput(['email' => $email])
                ->withErrors(['email' => 'Kode tidak dapat dikirim saat ini. Coba lagi nanti atau masuk dengan cara lain, dan beri tahu Owner.']),
            default => redirect()->route('login.email-code.verify')
                ->with('success', 'Bila email ' . EmailLoginCode::mask($email) . ' terdaftar dan aktif, kode 6 digit sudah dikirim. Cek juga folder Spam.'),
        };
    }

    /** Langkah 2: ketik kode */
    public function verifyForm()
    {
        $email = session(self::SESSION_EMAIL);
        if (!$email) {
            return redirect()->route('login.email-code');
        }

        return view('auth.email-code', [
            'step' => 'code',
            'email' => $email,
            'maskedEmail' => EmailLoginCode::mask($email),
            'remember' => (bool) session(self::SESSION_REMEMBER, false),
            'minutes' => EmailLoginCode::TTL_MINUTES,
        ]);
    }

    public function verify(Request $request, EmailLoginCode $codes)
    {
        $email = session(self::SESSION_EMAIL);
        if (!$email) {
            return redirect()->route('login.email-code');
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'max:12'],
        ], [
            'code.required' => 'Kode wajib diisi.',
        ]);

        [$result, $user, $message] = $codes->verify($email, $data['code']);
        if ($result !== EmailLoginCode::OK) {
            return back()->withErrors(['code' => $message]);
        }

        $remember = $request->boolean('remember');
        session()->forget([self::SESSION_EMAIL, self::SESSION_REMEMBER]);

        Auth::login($user, $remember);
        $request->session()->regenerate();
        AuditTrail::record('LOGIN_OTP', 'AUTH', ['email' => $user->email, 'tetap_masuk' => $remember]);

        // Sudah masuk tapi belum punya passkey: tawarkan mendaftarkan perangkat ini
        $hint = $user->webAuthnCredentials()->exists()
            ? null
            : 'Berhasil masuk dengan kode email. Supaya lain kali cukup sidik jari, daftarkan perangkat ini di Profil → Passkey.';

        return redirect()->intended(LoginController::homeFor($user))->with('success', $hint);
    }
}
