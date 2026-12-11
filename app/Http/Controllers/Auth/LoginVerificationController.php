<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditTrail;
use App\Models\User;
use App\Services\DeviceTrust;
use App\Services\EmailLoginCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Langkah kedua login dengan password: kode 6 digit dikirim ke email akun,
 * dan akun baru terbuka setelah kode itu diketik.
 */
class LoginVerificationController extends Controller
{
    private const SESSION_KEY = 'login_verify';
    /** Menit untuk menyelesaikan verifikasi sebelum harus mengulang dari halaman login */
    private const PENDING_MINUTES = 15;

    /** Dipanggil LoginController setelah email + password benar */
    public static function start(Request $request, User $user, bool $remember, EmailLoginCode $codes): RedirectResponse
    {
        [$result] = $codes->send($user);

        if ($result === EmailLoginCode::FAILED) {
            return redirect()->route('login')->withInput($request->only('email'))->withErrors([
                'email' => 'Kode verifikasi tidak dapat dikirim ke email Anda saat ini. Coba lagi nanti atau masuk dengan Google/sidik jari, dan beri tahu Owner.',
            ]);
        }

        $request->session()->put(self::SESSION_KEY, [
            'user_id' => $user->id,
            'remember' => $remember,
            'expires_at' => now()->addMinutes(self::PENDING_MINUTES)->timestamp,
        ]);

        $redirect = redirect()->route('login.verify');

        return $result === EmailLoginCode::THROTTLED
            ? $redirect->with('success', 'Kode verifikasi baru saja dikirim ke ' . EmailLoginCode::mask($user->email) . '. Pakai kode terakhir yang masuk ke email.')
            : $redirect->with('success', 'Kode verifikasi sudah dikirim ke ' . EmailLoginCode::mask($user->email) . '. Cek juga folder Spam.');
    }

    public function show(Request $request)
    {
        if (!$user = $this->pendingUser($request)) {
            return $this->expired($request);
        }

        return view('auth.verify-code', [
            'maskedEmail' => EmailLoginCode::mask($user->email),
            'minutes' => EmailLoginCode::TTL_MINUTES,
        ]);
    }

    public function verify(Request $request, EmailLoginCode $codes, DeviceTrust $trust)
    {
        if (!$user = $this->pendingUser($request)) {
            return $this->expired($request);
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:12']], ['code.required' => 'Kode wajib diisi.']);

        [$result, $message] = $codes->verify($user, $data['code']);
        if ($result !== EmailLoginCode::OK) {
            return back()->withErrors(['code' => $message]);
        }

        $remember = (bool) $request->session()->get(self::SESSION_KEY . '.remember', false);
        $request->session()->forget(self::SESSION_KEY);

        Auth::login($user, $remember);
        $request->session()->regenerate();
        // "Ingat saya": login berikutnya di perangkat ini tidak diminta kode lagi
        if ($remember) {
            $trust->trust($request, $user);
        }
        AuditTrail::record('LOGIN', 'AUTH', ['email' => $user->email, 'ingat_saya' => $remember, 'verifikasi' => 'kode email']);

        return redirect()->intended(LoginController::homeFor($user));
    }

    public function resend(Request $request, EmailLoginCode $codes)
    {
        if (!$user = $this->pendingUser($request)) {
            return $this->expired($request);
        }

        [$result, $wait] = $codes->send($user);

        return match ($result) {
            EmailLoginCode::THROTTLED => back()->withErrors(['code' => "Kode baru bisa diminta lagi dalam {$wait} detik. Pakai kode terakhir yang sudah masuk ke email."]),
            EmailLoginCode::FAILED => back()->withErrors(['code' => 'Kode tidak dapat dikirim saat ini. Coba lagi nanti atau masuk dengan Google/sidik jari.']),
            default => back()->with('success', 'Kode baru sudah dikirim ke ' . EmailLoginCode::mask($user->email) . '. Kode lama tidak berlaku lagi.'),
        };
    }

    public function cancel(Request $request)
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('login');
    }

    /** User yang sedang diverifikasi, bila belum kedaluwarsa dan akunnya masih aktif */
    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get(self::SESSION_KEY);
        if (!$pending || ($pending['expires_at'] ?? 0) < now()->timestamp) {
            return null;
        }

        return User::whereKey($pending['user_id'])->where('status', 'AKTIF')->first();
    }

    private function expired(Request $request)
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('login')->withErrors(['email' => 'Waktu verifikasi habis. Silakan masuk lagi.']);
    }
}
