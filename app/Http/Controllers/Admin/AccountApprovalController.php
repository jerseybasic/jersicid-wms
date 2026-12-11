<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditTrail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Persetujuan Akun: pendaftar lewat Google menunggu di sini sampai Owner/Supervisor
 * menyetujui (sambil memilih role) atau menolaknya.
 */
class AccountApprovalController extends Controller
{
    /** Role yang boleh diberikan saat menyetujui. Role OWNER hanya lewat Kelola User. */
    public static function assignableRoles(User $approver): array
    {
        return $approver->role === 'OWNER'
            ? ['STAFF_GUDANG', 'ADMIN_GUDANG', 'SUPERVISOR']
            : ['STAFF_GUDANG', 'ADMIN_GUDANG'];
    }

    public function index(Request $request)
    {
        $pending = User::where('status', 'MENUNGGU')->orderBy('created_at')->get();
        $rejected = User::where('status', 'DITOLAK')->latest('updated_at')->limit(50)->get();
        $roles = self::assignableRoles($request->user());

        return view('admin.account-approvals.index', compact('pending', 'rejected', 'roles'));
    }

    public function approve(Request $request, string $id)
    {
        $user = $this->waitingUser($id, ['MENUNGGU', 'DITOLAK']);

        $validated = $request->validate([
            'role' => ['required', Rule::in(self::assignableRoles($request->user()))],
            'workspace_default' => ['required', 'in:UTAMA,GUDANG,PACKING,PO'],
        ], [
            'role.in' => 'Role ini tidak bisa Anda berikan.',
        ]);

        $oldStatus = $user->status;
        $user->update(['status' => 'AKTIF'] + $validated);

        AuditTrail::record('APPROVE_ACCOUNT', 'USER',
            ['user' => $user->name, 'email' => $user->email, 'role' => $user->role, 'workspace_default' => $user->workspace_default, 'status' => 'AKTIF'],
            ['status' => $oldStatus]);

        return back()->with('success', "{$user->name} disetujui sebagai " . self::roleLabel($user->role) . '. Sekarang dia bisa masuk dengan Google.');
    }

    public function reject(Request $request, string $id)
    {
        $user = $this->waitingUser($id, ['MENUNGGU']);

        $user->update(['status' => 'DITOLAK']);
        AuditTrail::record('REJECT_ACCOUNT', 'USER',
            ['user' => $user->name, 'email' => $user->email, 'status' => 'DITOLAK'],
            ['status' => 'MENUNGGU']);

        return back()->with('success', "Pendaftaran {$user->name} ditolak.");
    }

    public static function roleLabel(string $role): string
    {
        return [
            'OWNER' => 'Owner',
            'SUPERVISOR' => 'Supervisor',
            'ADMIN_GUDANG' => 'Admin Gudang',
            'STAFF_GUDANG' => 'Staf Gudang',
        ][$role] ?? $role;
    }

    /** Hanya pendaftar dengan status tertentu; akun aktif tidak bisa diubah dari halaman ini */
    private function waitingUser(string $id, array $statuses): User
    {
        return User::whereIn('status', $statuses)->findOrFail($id);
    }
}
