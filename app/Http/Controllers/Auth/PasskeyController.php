<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditTrail;
use App\Models\User;
use App\Services\PasskeyName;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laragear\WebAuthn\Http\Requests\AssertedRequest;
use Laragear\WebAuthn\Http\Requests\AssertionRequest;
use Laragear\WebAuthn\Http\Requests\AttestationRequest;
use Laragear\WebAuthn\Http\Requests\AttestedRequest;
use Laragear\WebAuthn\Models\WebAuthnCredential;
use Laragear\WebAuthn\WebAuthnData;

class PasskeyController extends Controller
{
    public const MAX_PER_USER = 10;

    public function registerOptions(AttestationRequest $request)
    {
        if ($request->user()->webAuthnCredentials()->count() >= self::MAX_PER_USER) {
            return response()->json(['message' => 'Sudah ada ' . self::MAX_PER_USER . ' perangkat terdaftar. Hapus yang tidak dipakai dulu.'], 422);
        }

        return $request
            ->userless()
            ->using(fn (User $user) => WebAuthnData::make($user->email, $user->name))
            ->toCreate();
    }

    public function register(AttestedRequest $request): JsonResponse
    {
        $data = $request->validate([
            'alias' => ['nullable', 'string', 'max:60'],
        ]);

        $alias = trim((string) ($data['alias'] ?? '')) ?: PasskeyName::fromUserAgent((string) $request->userAgent());
        $request->save(['alias' => Str::limit(strip_tags($alias), 60, '')]);

        AuditTrail::record('PASSKEY_REGISTER', 'AUTH', ['perangkat' => $alias]);

        $message = "Perangkat \"{$alias}\" terdaftar. Lain kali cukup tekan \"Masuk dengan sidik jari / passkey\" di halaman login.";
        session()->flash('success', $message);

        return response()->json(['message' => $message]);
    }

    public function loginOptions(AssertionRequest $request)
    {
        return $request->toVerify(null);
    }

    public function login(AssertedRequest $request): JsonResponse
    {
        $remember = $request->boolean('remember');
        $credential = WebAuthnCredential::whereKey((string) $request->input('id'))->first();
        $owner = $credential?->authenticatable;

        $user = $request->login(remember: $remember, callbacks: [
            static fn ($user) => $user->status === 'AKTIF',
        ]);

        if (!$user) {
            [$reason, $message] = match (true) {
                !$credential || !$owner => ['passkey tidak dikenal', 'Passkey yang dipilih tidak terdaftar di WMS (sisa pendaftaran lama atau sudah dihapus). Coba lagi dan pilih passkey yang lain. Bila hanya ada satu, masuk dengan cara lain lalu daftarkan lagi di Profil.'],
                $credential->isDisabled() => ['passkey dinonaktifkan', 'Passkey ini sudah dinonaktifkan. Masuk dengan cara lain.'],
                $owner->status === 'MENUNGGU' => ['masih menunggu persetujuan', 'Pendaftaran Anda masih menunggu persetujuan Owner.'],
                $owner->status !== 'AKTIF' => ['akun tidak aktif', 'Akun Anda tidak aktif. Hubungi Owner.'],
                default => ['tanda tangan passkey tidak valid', 'Passkey gagal diperiksa. Coba lagi, atau masuk dengan cara lain.'],
            };
            AuditTrail::record('LOGIN_PASSKEY_FAILED', 'AUTH', [
                'email' => $owner?->email ?? '-',
                'perangkat' => $credential?->alias ?? '-',
                'alasan' => $reason,
            ], null, $owner?->id);

            return response()->json(['message' => $message, 'unknown_credential' => !$credential || !$owner], 422);
        }

        $credential->forceFill(['last_used_at' => now()])->save();
        AuditTrail::record('LOGIN_PASSKEY', 'AUTH', [
            'email' => $user->email,
            'perangkat' => $credential->alias ?? '-',
            'ingat_saya' => $remember,
        ]);

        return response()->json(['redirect' => redirect()->intended(LoginController::homeFor($user))->getTargetUrl()]);
    }

    public function destroy(Request $request, string $id)
    {
        $credential = $request->user()->webAuthnCredentials()->whereKey($id)->firstOrFail();
        $alias = $credential->alias ?? '-';
        $credential->delete();

        AuditTrail::record('PASSKEY_DELETE', 'AUTH', null, ['perangkat' => $alias]);

        return back()->with('success', "Passkey \"{$alias}\" dihapus. Perangkat itu tidak bisa lagi masuk dengan sidik jari.");
    }
}
