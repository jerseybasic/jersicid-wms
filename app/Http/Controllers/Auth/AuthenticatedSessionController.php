<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);
        $user = User::where('email', $request->email)->first();
        if (!$user) {
            return back()->withErrors([
                'email' => 'Email tidak terdaftar.',
            ])->onlyInput('email');
        }
        if ($user->status !== 'AKTIF') {
            return back()->withErrors([
                'email' => 'Akun Anda belum diaktifkan. Silakan hubungi admin.',
            ])->onlyInput('email');
        }
        $remember = $request->boolean('remember');
        if (!Auth::attempt($request->only('email', 'password'), $remember)) {
            return back()->withErrors([
                'email' => 'Password yang Anda masukkan salah.',
            ])->onlyInput('email');
        }
        $request->session()->regenerate();
        \App\Models\AuditTrail::create([
            'user_id' => $user->id,
            'action' => 'LOGIN',
            'module' => 'AUTH',
            'new_values' => json_encode([
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'remember_me' => $remember,
            ]),
            'ip_address' => $request->ip(),
        ]);
        return $this->redirectBasedOnRole($user);
    }
    private function redirectBasedOnRole($user): RedirectResponse
    {
        $role = $user->role;
        if ($role === 'OWNER') {
            return redirect()->intended(route('dashboard.owner'));
        }
        if (in_array($role, ['SUPERVISOR', 'STAFF_GUDANG'])) {
            return redirect()->intended(route('dashboard.gudang'));
        }

        if (in_array($role, ['SUBLIM', 'KONVEKSI'])) {
            return redirect()->intended(route('po.index'));
        }

        return redirect()->intended(route('dashboard'));
    }
    public function destroy(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if ($user) {
            \App\Models\AuditTrail::create([
                'user_id' => $user->id,
                'action' => 'LOGOUT',
                'module' => 'AUTH',
                'new_values' => json_encode([
                    'ip' => $request->ip(),
                ]),
                'ip_address' => $request->ip(),
            ]);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
