@php
    use App\Http\Controllers\Admin\AccountApprovalController;
    $workspaces = ['GUDANG' => 'Gudang', 'PACKING' => 'Packing', 'PO' => 'Purchase Order', 'UTAMA' => 'Utama'];
@endphp
<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="font-semibold text-xl text-white leading-tight">Persetujuan Akun</h2>
            <p class="text-sm text-slate-400 mt-1">Orang yang mendaftar lewat "Masuk dengan Google" baru bisa masuk setelah disetujui di sini</p>
        </div>
    </x-slot>

    <div class="space-y-6">
        @if (session('success'))
            <div class="p-4 bg-emerald-900/30 border border-emerald-500/50 text-emerald-400 rounded-xl">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="p-4 bg-red-900/30 border border-red-500/50 text-red-400 rounded-xl">{{ $errors->first() }}</div>
        @endif

        @unless (\App\Services\GoogleLogin::enabled())
            <div class="p-4 bg-amber-900/20 border border-amber-500/40 text-amber-300 rounded-xl text-sm">
                Login dengan Google belum diaktifkan, jadi tombolnya belum muncul di halaman login.
                Isi <span class="font-mono">GOOGLE_CLIENT_ID</span> dan <span class="font-mono">GOOGLE_CLIENT_SECRET</span> di file .env server.
            </div>
        @endunless

        <section class="bg-slate-900 border border-slate-800 rounded-2xl overflow-hidden">
            <div class="px-4 py-3 border-b border-slate-800 flex items-center justify-between gap-3">
                <h3 class="font-semibold text-white">Menunggu persetujuan</h3>
                <span class="text-xs text-slate-400">{{ $pending->count() }} pendaftar</span>
            </div>
            @forelse ($pending as $user)
                <div class="px-4 py-4 border-b border-slate-800 last:border-0 flex flex-col lg:flex-row lg:items-center gap-3" data-pending="{{ $user->email }}">
                    <div class="flex items-center gap-3 flex-1 min-w-0">
                        <x-avatar :user="$user" size="w-10 h-10 text-sm" />
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-white truncate">{{ $user->name }}</p>
                            <p class="text-xs text-slate-400 truncate">{{ $user->email }}</p>
                            <p class="text-xs text-slate-500">Mendaftar {{ $user->created_at->format('d M Y H:i') }}</p>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('account-approvals.approve', $user->id) }}" class="flex flex-col sm:flex-row sm:items-end gap-2">
                        @csrf
                        @method('PATCH')
                        <label class="text-xs text-slate-400">
                            Role
                            <select name="role" required class="mt-1 block w-full sm:w-40 bg-slate-950 border border-slate-700 text-white text-sm rounded-lg">
                                @foreach ($roles as $role)
                                    <option value="{{ $role }}">{{ AccountApprovalController::roleLabel($role) }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="text-xs text-slate-400">
                            Halaman awal
                            <select name="workspace_default" required class="mt-1 block w-full sm:w-40 bg-slate-950 border border-slate-700 text-white text-sm rounded-lg">
                                @foreach ($workspaces as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button type="submit" class="h-[38px] px-4 bg-emerald-600 hover:bg-emerald-500 text-on-accent text-sm font-semibold rounded-lg">Setujui</button>
                    </form>
                    <form method="POST" action="{{ route('account-approvals.reject', $user->id) }}"
                        onsubmit="return confirm('Tolak pendaftaran {{ e($user->email) }}? Email ini tidak bisa mendaftar lagi kecuali Anda setujui nanti.')">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="w-full h-[38px] px-4 bg-slate-800 hover:bg-red-900/60 text-red-300 text-sm font-semibold rounded-lg">Tolak</button>
                    </form>
                </div>
            @empty
                <p class="px-4 py-6 text-sm text-slate-500 text-center">Tidak ada pendaftar yang menunggu persetujuan.</p>
            @endforelse
        </section>

        @if ($rejected->isNotEmpty())
            <section class="bg-slate-900 border border-slate-800 rounded-2xl overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-800">
                    <h3 class="font-semibold text-white">Pernah ditolak</h3>
                    <p class="text-xs text-slate-400 mt-0.5">Email ini tidak bisa masuk. Bila keliru, pilih role lalu setujui.</p>
                </div>
                @foreach ($rejected as $user)
                    <div class="px-4 py-3 border-b border-slate-800 last:border-0 flex flex-col lg:flex-row lg:items-center gap-3" data-rejected="{{ $user->email }}">
                        <div class="flex-1 min-w-0">
                            <p class="text-sm text-white truncate">{{ $user->name }} <span class="text-slate-400">· {{ $user->email }}</span></p>
                            <p class="text-xs text-slate-500">Ditolak {{ $user->updated_at->format('d M Y H:i') }}</p>
                        </div>
                        <form method="POST" action="{{ route('account-approvals.approve', $user->id) }}" class="flex flex-col sm:flex-row gap-2">
                            @csrf
                            @method('PATCH')
                            <select name="role" required class="bg-slate-950 border border-slate-700 text-white text-sm rounded-lg">
                                @foreach ($roles as $role)
                                    <option value="{{ $role }}">{{ AccountApprovalController::roleLabel($role) }}</option>
                                @endforeach
                            </select>
                            <input type="hidden" name="workspace_default" value="GUDANG">
                            <button type="submit" class="h-[38px] px-4 bg-slate-800 hover:bg-emerald-700 text-emerald-300 text-sm font-semibold rounded-lg">Setujui</button>
                        </form>
                    </div>
                @endforeach
            </section>
        @endif

        <p class="text-xs text-slate-500">
            Role Owner tidak bisa diberikan dari sini. Setelah disetujui, role dan data lainnya bisa diubah di
            @if (auth()->user()->role === 'OWNER')
                <a href="{{ route('users.index') }}" class="text-cyan-400 hover:text-cyan-300">Kelola User</a>.
            @else
                Kelola User oleh Owner.
            @endif
        </p>
    </div>
</x-app-layout>
