<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditTrail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index()
    {
        // Pendaftar Google yang belum disetujui/ditolak diurus di halaman Persetujuan Akun
        $users = User::whereIn('status', ['AKTIF', 'NONAKTIF'])->orderBy('created_at', 'desc')->paginate(15);
        $byStatus = User::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $stats = [
            'total' => (int) ($byStatus['AKTIF'] ?? 0) + (int) ($byStatus['NONAKTIF'] ?? 0),
            'aktif' => (int) ($byStatus['AKTIF'] ?? 0),
            'nonaktif' => (int) ($byStatus['NONAKTIF'] ?? 0),
            'owner' => User::where('role', 'OWNER')->whereIn('status', ['AKTIF', 'NONAKTIF'])->count(),
        ];
        $pendingCount = (int) ($byStatus['MENUNGGU'] ?? 0);

        return view('admin.users.index', compact('users', 'stats', 'pendingCount'));
    }

    public function create()
    {
        return view('admin.users.create');
    }

    public function store(Request $request)
    {
        // Nomor boleh diketik dengan spasi atau tanda hubung
        $request->merge(['whatsapp' => preg_replace('/[\s\-().]/', '', (string) $request->input('whatsapp')) ?: null]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z\s]+$/'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'role' => ['required', 'in:OWNER,SUPERVISOR,ADMIN_GUDANG,STAFF_GUDANG,SUBLIM,KONVEKSI'],
            'workspace_default' => ['required', 'in:UTAMA,GUDANG,PACKING,PO'],
            'status' => ['required', 'in:AKTIF,NONAKTIF'],
            'whatsapp' => ['nullable', 'string', 'regex:/^(\+?62|0)8\d{7,12}$/'],
            'notify_whatsapp' => ['nullable', 'boolean'],
        ], [
            'name.regex' => 'Nama hanya boleh mengandung huruf dan spasi.',
            'password.min' => 'Password minimal 12 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
            'whatsapp.regex' => 'Nomor WhatsApp harus nomor HP Indonesia, contoh 081234567890.',
        ]);

        $user = User::create([
            'id' => (string) Str::uuid(),
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'workspace_default' => $validated['workspace_default'],
            'status' => $validated['status'],
            'whatsapp' => $validated['whatsapp'] ?? null,
            'notify_whatsapp' => $request->boolean('notify_whatsapp') && !empty($validated['whatsapp']),
        ]);

        AuditTrail::record('CREATE', 'USER', self::auditFields($user));

        return redirect()->route('users.index')
            ->with('success', 'User ditambahkan.');
    }

    public function edit($id)
    {
        $user = User::findOrFail($id);
        return view('admin.users.edit', compact('user'));
    }

    public function update(Request $request, $id)
    {
        $user = User::findOrFail($id);

        // Nomor boleh diketik dengan spasi atau tanda hubung
        $request->merge(['whatsapp' => preg_replace('/[\s\-().]/', '', (string) $request->input('whatsapp')) ?: null]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z\s]+$/'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'role' => ['required', 'in:OWNER,SUPERVISOR,ADMIN_GUDANG,STAFF_GUDANG,SUBLIM,KONVEKSI'],
            'workspace_default' => ['required', 'in:UTAMA,GUDANG,PACKING,PO'],
            'status' => ['required', 'in:AKTIF,NONAKTIF'],
            'whatsapp' => ['nullable', 'string', 'regex:/^(\+?62|0)8\d{7,12}$/'],
            'notify_whatsapp' => ['nullable', 'boolean'],
            'password' => ['nullable', 'string', 'min:12', 'confirmed'],
        ], [
            'name.regex' => 'Nama hanya boleh mengandung huruf dan spasi.',
            'password.min' => 'Password minimal 12 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
            'whatsapp.regex' => 'Nomor WhatsApp harus nomor HP Indonesia, contoh 081234567890.',
        ]);

        $updateData = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'workspace_default' => $validated['workspace_default'],
            'status' => $validated['status'],
            'whatsapp' => $validated['whatsapp'] ?? null,
            'notify_whatsapp' => $request->boolean('notify_whatsapp') && !empty($validated['whatsapp']),
        ];

        $before = self::auditFields($user);
        if (!empty($validated['password'])) {
            $updateData['password'] = Hash::make($validated['password']);
        }

        $user->update($updateData);

        [$old, $new] = AuditTrail::changes($before, self::auditFields($user));
        if (!empty($validated['password'])) {
            $new['password'] = 'diganti';
        }
        if ($new) {
            AuditTrail::record('UPDATE', 'USER', ['user' => $user->name] + $new, $old);
        }

        return redirect()->route('users.index')
            ->with('success', 'User diperbarui.');
    }

    public function destroy($id)
    {
        $user = User::findOrFail($id);

        // Cegah hapus diri sendiri
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Akun sendiri tidak bisa dihapus.');
        }

        $user->delete();
        AuditTrail::record('DELETE', 'USER', self::auditFields($user));

        return redirect()->route('users.index')
            ->with('success', 'User dihapus.');
    }

    /** Data user yang dicatat di riwayat (tanpa password) */
    private static function auditFields(User $user): array
    {
        return [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'workspace_default' => $user->workspace_default,
            'status' => $user->status,
            'whatsapp' => $user->whatsapp,
            'notify_whatsapp' => (bool) $user->notify_whatsapp,
        ];
    }

    public function toggleStatus($id)
    {
        $user = User::findOrFail($id);

        if ($user->id === auth()->id()) {
            return back()->with('error', 'Status akun sendiri tidak bisa diubah.');
        }

        $newStatus = $user->status === 'AKTIF' ? 'NONAKTIF' : 'AKTIF';
        $user->update(['status' => $newStatus]);
        AuditTrail::record('TOGGLE_STATUS', 'USER', ['user' => $user->name, 'status' => $newStatus], ['status' => $newStatus === 'AKTIF' ? 'NONAKTIF' : 'AKTIF']);

        $redirect = back()->with('success', "Status user {$user->name} diubah menjadi {$newStatus}!");

        // Tombol "Batalkan" di notifikasi: kirim ulang toggle yang sama (sekali saja)
        return request()->boolean('undone') ? $redirect
            : $redirect->with('undo', ['url' => route('users.toggle-status', $user->id), 'method' => 'PATCH', 'fields' => ['undone' => 1]]);
    }
}
