<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-4">
            <a href="{{ $backUrl }}"
                class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-white text-sm font-semibold rounded-xl transition-all flex items-center gap-2 border border-slate-700">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                Kembali
            </a>
            <div>
                <h2 class="font-semibold text-xl text-white leading-tight">Edit Profil</h2>
                <p class="text-sm text-slate-400 mt-1">Perbarui informasi akun Anda</p>
            </div>
        </div>
    </x-slot>

    <div class="max-w-2xl mx-auto">
        @if (session('success'))
            <div
                class="p-4 bg-emerald-900/30 border border-emerald-500/50 text-emerald-400 rounded-xl mb-6 flex items-start gap-3">
                <svg class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 shadow-xl">
            <form method="POST" action="{{ route('settings.profile.update') }}" enctype="multipart/form-data" class="space-y-4"
                x-data="{ preview: null, remove: false }">
                @csrf
                @method('PUT')

                @if ($errors->any())
                    <div class="p-4 bg-red-900/30 border border-red-500/50 rounded-xl">
                        <ul class="text-sm text-red-400 space-y-1">
                            @foreach ($errors->all() as $error)
                                <li>• {{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="flex items-center gap-4">
                    <div class="relative">
                        <template x-if="preview">
                            <img :src="preview" alt="" class="w-20 h-20 rounded-full object-cover border-2 border-cyan-500/30">
                        </template>
                        <div x-show="!preview" :class="remove ? 'opacity-30' : ''">
                            <x-avatar :user="$user" size="w-20 h-20 text-2xl" />
                        </div>
                    </div>
                    <div class="space-y-2">
                        <label class="inline-block px-4 py-2 bg-slate-800 hover:bg-slate-700 text-white text-sm font-semibold rounded-xl border border-slate-700 cursor-pointer transition-all">
                            {{ $user->profile_photo_path ? 'Ganti foto' : 'Pilih foto' }}
                            <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="hidden"
                                @change="const f = $event.target.files[0]; preview = f ? URL.createObjectURL(f) : null; if (f) remove = false">
                        </label>
                        @if ($user->profile_photo_path)
                            <label class="flex items-center gap-2 text-sm text-slate-400">
                                <input type="checkbox" name="remove_photo" value="1" x-model="remove" :disabled="preview !== null"
                                    class="w-4 h-4 rounded border-slate-600 bg-slate-800 text-cyan-500 focus:ring-cyan-500"/>
                                Hapus foto
                            </label>
                        @endif
                        <p class="text-xs text-slate-500">JPG, PNG, atau WEBP, maksimal 5 MB. Foto dipotong persegi otomatis.</p>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-300 mb-2">Nama Lengkap</label>
                    <input type="text" name="name" value="{{ old('name', $user->name) }}" required
                        class="w-full px-4 py-3 bg-slate-800 border border-slate-700 rounded-xl text-white focus:border-cyan-400 focus:outline-none transition-all" />
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-300 mb-2">Email</label>
                    <input type="email" name="email" value="{{ old('email', $user->email) }}" required
                        class="w-full px-4 py-3 bg-slate-800 border border-slate-700 rounded-xl text-white focus:border-cyan-400 focus:outline-none transition-all" />
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-300 mb-2">Role</label>
                    <input type="text" value="{{ $user->role }}" disabled
                        class="w-full px-4 py-3 bg-slate-800/50 border border-slate-700 rounded-xl text-slate-500 cursor-not-allowed" />
                </div>

                <div class="flex items-center gap-3 pt-4 border-t border-slate-800">
                    <a href="{{ $backUrl }}"
                        class="px-6 py-3 bg-slate-800 hover:bg-slate-700 text-white font-semibold rounded-xl border border-slate-700 transition-all">Batal</a>
                    <button type="submit"
                        class="flex-1 py-3 bg-gradient-to-r from-cyan-500 to-cyan-600 hover:from-cyan-400 hover:to-cyan-500 text-slate-900 font-bold rounded-xl shadow-lg shadow-cyan-500/25 transition-all">
                        Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>

        {{-- ==================== PASSKEY: SIDIK JARI / FACE ID ==================== --}}
        <div id="passkey" class="mt-6 bg-slate-900 border border-slate-800 rounded-2xl p-5 sm:p-6 shadow-xl"
            x-data="passkeyRegister(@js(['options' => route('settings.passkey.register.options'), 'save' => route('settings.passkey.register')]))">
            <div class="flex items-start gap-3">
                <span class="flex-none w-10 h-10 rounded-xl bg-cyan-500/10 text-cyan-400 flex items-center justify-center">
                    <svg class="w-[22px] h-[22px]" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 11c0 3.5-1 6.5-2.6 9M7.5 8.6A5 5 0 0117 11c0 1.5-.1 3-.4 4.4M4.6 15.5C4.9 14 5 12.5 5 11a7 7 0 0111.8-5.1M19 11c0 2.8-.4 5.4-1.2 7.6M12 7a4 4 0 00-4 4c0 2.7-.5 5.2-1.5 7.4M15.3 19.6c.3-1 .5-2 .6-3" /></svg>
                </span>
                <div class="min-w-0">
                    <h3 class="font-semibold text-white">Masuk dengan sidik jari / passkey</h3>
                    <p class="text-sm text-slate-400 mt-0.5">Daftarkan HP atau laptop ini sekali. Lain kali cukup sentuh sidik jari, Face ID, atau PIN layar, tanpa mengetik password.</p>
                </div>
            </div>

            @unless ($isSecure)
                <p class="mt-4 p-3 rounded-xl bg-amber-500/10 border border-amber-500/30 text-sm text-amber-400">
                    Passkey hanya bisa dipakai lewat alamat <strong>https://</strong>. Buka WMS lewat alamat HTTPS resminya untuk mendaftarkan perangkat.
                </p>
            @endunless

            <div class="mt-4 flex flex-col sm:flex-row gap-2.5" x-show="passkeyOk">
                <input type="text" x-model="alias" maxlength="60" placeholder="Nama perangkat (opsional), mis. HP Rina"
                    class="flex-1 min-w-0 px-4 py-3 bg-slate-800 border border-slate-700 rounded-xl text-white placeholder-slate-500 focus:border-cyan-400 focus:outline-none">
                <button type="button" data-passkey-register @click="register()" :disabled="busy"
                    class="px-5 py-3 bg-gradient-to-r from-cyan-500 to-cyan-600 hover:from-cyan-400 hover:to-cyan-500 text-slate-900 font-bold rounded-xl disabled:opacity-60 transition-all whitespace-nowrap">
                    <span x-text="busy ? 'Menunggu sidik jari...' : 'Daftarkan perangkat ini'">Daftarkan perangkat ini</span>
                </button>
            </div>
            <p x-show="!passkeyOk" x-cloak class="mt-4 text-sm text-slate-400">Browser atau alamat ini belum mendukung passkey. Coba Chrome/Safari terbaru lewat alamat HTTPS.</p>
            <p x-show="error" x-cloak x-text="error" role="alert" class="mt-2 text-sm text-red-400"></p>

            <div class="mt-5">
                <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Perangkat terdaftar ({{ $passkeys->count() }})</p>
                @forelse ($passkeys as $passkey)
                    <div class="mt-2 flex items-center gap-3 p-3 rounded-xl bg-slate-800/60 border border-slate-700/70" data-passkey-row>
                        <svg class="flex-none w-5 h-5 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="7" y="2.5" width="10" height="19" rx="2" /><path stroke-linecap="round" d="M11 18.5h2" /></svg>
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-semibold text-white truncate">{{ $passkey->alias ?: 'Perangkat' }}</p>
                            <p class="text-xs text-slate-400">
                                Didaftarkan {{ $passkey->created_at?->translatedFormat('d M Y') }}
                                · {{ $passkey->last_used_at ? 'terakhir dipakai ' . \Illuminate\Support\Carbon::parse($passkey->last_used_at)->diffForHumans() : 'belum pernah dipakai' }}
                            </p>
                        </div>
                        <form method="POST" action="{{ route('settings.passkey.destroy', $passkey->id) }}"
                            onsubmit="return confirm(@js('Hapus passkey "' . ($passkey->alias ?: 'Perangkat') . '"? Perangkat itu tidak bisa lagi masuk dengan sidik jari.'))">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-3 py-2 text-xs font-semibold rounded-lg text-red-400 border border-red-500/30 hover:bg-red-500/10 transition-colors">Hapus</button>
                        </form>
                    </div>
                @empty
                    <p class="mt-2 text-sm text-slate-500">Belum ada. Daftarkan perangkat yang biasa Anda pakai.</p>
                @endforelse
            </div>
        </div>

        {{-- ==================== PERANGKAT LAIN ==================== --}}
        <div class="mt-6 mb-6 bg-slate-900 border border-slate-800 rounded-2xl p-5 sm:p-6 shadow-xl flex flex-col sm:flex-row sm:items-center gap-4">
            <div class="flex-1 min-w-0">
                <h3 class="font-semibold text-white">HP hilang atau lupa keluar?</h3>
                <p class="text-sm text-slate-400 mt-0.5">Keluarkan akun ini dari semua HP dan komputer lain, termasuk yang dicentang "Ingat saya" (perangkat itu akan diminta kode verifikasi lagi). Perangkat ini tetap masuk. Hapus juga passkey perangkat yang hilang di atas.</p>
            </div>
            <form method="POST" action="{{ route('settings.logout-other-devices') }}"
                onsubmit="return confirm('Keluarkan akun ini dari semua perangkat lain?')">
                @csrf
                <button type="submit" class="w-full sm:w-auto px-4 py-3 text-sm font-semibold rounded-xl text-amber-400 border border-amber-500/40 hover:bg-amber-500/10 transition-colors whitespace-nowrap">Keluarkan perangkat lain</button>
            </form>
        </div>
    </div>
</x-app-layout>
