<x-app-layout>
    <x-slot name="header">
        <div>
            <h2 class="font-semibold text-xl text-white leading-tight">{{ __('Pengaturan Sistem') }}</h2>
            <p class="text-sm text-slate-400 mt-1">Konfigurasi aplikasi dan informasi sistem</p>
        </div>
    </x-slot>

    <div class="max-w-4xl mx-auto space-y-6">

        @if(session('success'))
            <div class="p-4 bg-emerald-900/30 border border-emerald-500/50 text-emerald-400 rounded-xl flex items-start gap-3">
                <svg class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        <!-- System Info Card -->
        <div class="bg-gradient-to-br from-slate-800 to-slate-900 border border-slate-700/50 rounded-2xl p-6 shadow-xl">
            <h3 class="text-lg font-semibold text-white mb-4 flex items-center gap-2">
                <svg class="w-5 h-5 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                Informasi Sistem
            </h3>
            
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <div class="bg-slate-900/50 rounded-xl p-4 border border-slate-700/50">
                    <p class="text-xs text-slate-400 mb-1">Laravel Version</p>
                    <p class="text-lg font-bold text-cyan-400">{{ $stats['laravel_version'] }}</p>
                </div>
                <div class="bg-slate-900/50 rounded-xl p-4 border border-slate-700/50">
                    <p class="text-xs text-slate-400 mb-1">PHP Version</p>
                    <p class="text-lg font-bold text-cyan-400">{{ $stats['php_version'] }}</p>
                </div>
                <div class="bg-slate-900/50 rounded-xl p-4 border border-slate-700/50">
                    <p class="text-xs text-slate-400 mb-1">Total Users</p>
                    <p class="text-lg font-bold text-white">{{ $stats['total_users'] }}</p>
                </div>
                <div class="bg-slate-900/50 rounded-xl p-4 border border-slate-700/50">
                    <p class="text-xs text-slate-400 mb-1">Active SKUs</p>
                    <p class="text-lg font-bold text-white">{{ number_format($stats['active_skus']) }}</p>
                </div>
            </div>
        </div>

        @if ($errors->any())
            <div class="p-4 bg-red-900/30 border border-red-500/50 text-red-400 rounded-xl">{{ $errors->first() }}</div>
        @endif

        <!-- Data perusahaan & stok -->
        <div class="bg-gradient-to-br from-slate-800 to-slate-900 border border-slate-700/50 rounded-2xl p-6 shadow-xl">
            <h3 class="text-lg font-semibold text-white mb-1">Data Perusahaan &amp; Stok</h3>
            <p class="text-sm text-slate-400 mb-4">Data perusahaan dicetak sebagai pengirim di label kirim.</p>

            <form method="POST" action="{{ route('settings.update') }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="company_name" class="block text-sm font-medium text-slate-300 mb-2">Nama perusahaan / toko</label>
                        <input type="text" id="company_name" name="company_name" required maxlength="100"
                            value="{{ old('company_name', $company['company_name']) }}" class="w-full px-4 py-3 bg-slate-800 border border-slate-700 rounded-xl text-white focus:border-cyan-400 focus:outline-none transition-all"/>
                    </div>
                    <div>
                        <label for="company_phone" class="block text-sm font-medium text-slate-300 mb-2">No. telepon</label>
                        <input type="text" id="company_phone" name="company_phone" maxlength="30"
                            value="{{ old('company_phone', $company['company_phone']) }}" class="w-full px-4 py-3 bg-slate-800 border border-slate-700 rounded-xl text-white focus:border-cyan-400 focus:outline-none transition-all"/>
                    </div>
                </div>
                <div>
                    <label for="company_address" class="block text-sm font-medium text-slate-300 mb-2">Alamat pengirim</label>
                    <input type="text" id="company_address" name="company_address" maxlength="255"
                        value="{{ old('company_address', $company['company_address']) }}" class="w-full px-4 py-3 bg-slate-800 border border-slate-700 rounded-xl text-white focus:border-cyan-400 focus:outline-none transition-all"/>
                </div>

                <div class="pt-4 border-t border-slate-700/50">
                    <label for="low_stock_threshold" class="block text-sm font-medium text-slate-300 mb-2">Batas stok menipis umum (pcs)</label>
                    <input type="number" id="low_stock_threshold" name="low_stock_threshold" required min="0"
                        value="{{ old('low_stock_threshold', $company['low_stock_threshold']) }}" class="w-full px-4 py-3 bg-slate-800 border border-slate-700 rounded-xl text-white focus:border-cyan-400 focus:outline-none transition-all md:w-48"/>
                    <p class="text-xs text-slate-500 mt-1">
                        Dipakai untuk SKU yang min stoknya 0 dan pernah ada stok di gudang. Isi 0 jika peringatan hanya memakai min stok per SKU.
                    </p>
                </div>

                <div class="pt-4 border-t border-slate-700/50">
                    <p class="text-sm font-medium text-slate-300 mb-2">Batas kirim order</p>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label for="ship_cutoff_hour" class="block text-xs text-slate-400 mb-1">Jam potong Senin–Jumat (0–23)</label>
                            <input type="number" id="ship_cutoff_hour" name="ship_cutoff_hour" min="0" max="23"
                                value="{{ old('ship_cutoff_hour', $company['ship_cutoff_hour']) }}" class="w-full px-4 py-3 bg-slate-800 border border-slate-700 rounded-xl text-white focus:border-cyan-400 focus:outline-none transition-all md:w-48"/>
                        </div>
                        <div>
                            <label for="ship_cutoff_hour_saturday" class="block text-xs text-slate-400 mb-1">Jam potong Sabtu (0–23)</label>
                            <input type="number" id="ship_cutoff_hour_saturday" name="ship_cutoff_hour_saturday" min="0" max="23"
                                value="{{ old('ship_cutoff_hour_saturday', $company['ship_cutoff_hour_saturday']) }}" class="w-full px-4 py-3 bg-slate-800 border border-slate-700 rounded-xl text-white focus:border-cyan-400 focus:outline-none transition-all md:w-48"/>
                        </div>
                        <div>
                            <label for="ship_grace_days" class="block text-xs text-slate-400 mb-1">Tambahan hari</label>
                            <input type="number" id="ship_grace_days" name="ship_grace_days" min="0" max="14"
                                value="{{ old('ship_grace_days', $company['ship_grace_days']) }}" class="w-full px-4 py-3 bg-slate-800 border border-slate-700 rounded-xl text-white focus:border-cyan-400 focus:outline-none transition-all md:w-48"/>
                        </div>
                    </div>
                    <label class="flex items-start gap-3 text-sm text-slate-300 mt-3">
                        <input type="checkbox" name="ship_on_sunday" value="1" @checked(old('ship_on_sunday', $company['ship_on_sunday']))
                            class="mt-0.5 w-4 h-4 rounded border-slate-600 bg-slate-800 text-cyan-500 focus:ring-cyan-500"/>
                        <span>Gudang juga mengirim di hari Minggu</span>
                    </label>
                    <p class="text-xs text-slate-500 mt-1">
                        Order yang masuk sebelum jam potong harus dikirim hari itu, sesudahnya hari kirim berikutnya. Jika hari Minggu tidak dicentang, order Sabtu setelah jam potong dan order hari Minggu harus dikirim Senin.
                        Batas dari file marketplace (jika ada) tetap dipakai. Pengingat WhatsApp untuk order yang belum dikirim masuk antrean 2 jam sebelum jam potong.
                    </p>
                </div>

                <div class="pt-4 border-t border-slate-700/50">
                    <label for="order_auto_complete_days" class="block text-sm font-medium text-slate-300 mb-2">Order Dikirim otomatis Selesai setelah (hari)</label>
                    <input type="number" id="order_auto_complete_days" name="order_auto_complete_days" min="0" max="{{ \App\Services\OrderAutoComplete::MAX_DAYS }}"
                        value="{{ old('order_auto_complete_days', $company['order_auto_complete_days']) }}" class="w-full px-4 py-3 bg-slate-800 border border-slate-700 rounded-xl text-white focus:border-cyan-400 focus:outline-none transition-all md:w-48"/>
                    <p class="text-xs text-slate-500 mt-1">
                        Order berstatus Dikirim yang sudah lebih dari sekian hari sejak dikirim otomatis menjadi Selesai (dicek tiap jam). Isi 0 untuk mematikan.
                        Bila paket returnya datang, scan no. resi di Terima Retur: order Dikirim atau Selesai berubah menjadi Diretur.
                    </p>
                    @php $autoLast = $company['auto_complete_last']; @endphp
                    <p class="text-xs text-slate-400 mt-1">
                        @if ($company['order_auto_complete_days'] === 0)
                            Selesai otomatis sedang mati.
                        @else
                            {{ $company['auto_complete_due'] }} order menunggu diselesaikan.
                            Pengecekan terakhir: {{ $autoLast['at'] ? $autoLast['at']->format('d/m/Y H:i') . ' (' . $autoLast['count'] . ' order diselesaikan)' : 'belum pernah' }}.
                        @endif
                    </p>
                </div>

                <div class="flex justify-end pt-2">
                    <button type="submit" class="px-6 py-3 bg-gradient-to-r from-cyan-500 to-cyan-600 hover:from-cyan-400 hover:to-cyan-500 text-slate-900 font-bold rounded-xl shadow-lg shadow-cyan-500/25 transition-all">
                        Simpan Pengaturan
                    </button>
                </div>
            </form>
        </div>

        <!-- Notifikasi WhatsApp -->
        <div class="bg-gradient-to-br from-slate-800 to-slate-900 border border-slate-700/50 rounded-2xl p-6 shadow-xl">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
                <h3 class="text-lg font-semibold text-white">Notifikasi WhatsApp</h3>
                @if ($whatsapp['ready'])
                    <span class="px-2 py-1 text-xs font-semibold rounded-lg bg-emerald-500/15 text-emerald-300">Aktif</span>
                @else
                    <span class="px-2 py-1 text-xs font-semibold rounded-lg bg-slate-700 text-slate-300">Belum aktif</span>
                @endif
            </div>
            <p class="text-sm text-slate-400 mb-4">Setiap pagi pukul 08:00, daftar SKU yang stoknya menipis masuk ke antrean WhatsApp. Pukul {{ sprintf('%02d:00', \App\Console\Commands\SendShipReminder::hour()) }} (2 jam sebelum jam potong), daftar order yang terlambat atau harus dikirim hari ini juga dikirim. Agen WhatsApp toko mengambil antrean ini lalu mengirimnya. Sambungkan nomor pengirim di kotak <b>Koneksi WhatsApp</b> di bawah.</p>

            @error('whatsapp')
                <div class="mb-4 p-3 bg-red-500/10 border border-red-500/30 rounded-xl text-sm text-red-300">{{ $message }}</div>
            @enderror

            <!-- Koneksi WhatsApp: agen ringan dikendalikan dari sini (QR, status, putuskan/sambung ulang) -->
            <div id="koneksi-whatsapp" class="mb-5 p-4 bg-slate-900/60 border border-slate-700 rounded-xl"
                 x-data="whatsAppAgent(@js($whatsapp['agent']), @js(route('settings.whatsapp.agent')))" x-init="start()">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                    <p class="text-sm font-semibold text-white">Koneksi WhatsApp</p>
                    <span class="px-2 py-1 text-xs font-semibold rounded-lg"
                          :class="{
                              'bg-emerald-500/15 text-emerald-300': agent.state === 'connected',
                              'bg-amber-500/15 text-amber-300': agent.state === 'qr' || agent.state === 'connecting',
                              'bg-red-500/15 text-red-300': agent.state === 'offline' || agent.state === 'logged_out',
                          }" x-text="agent.label">{{ $whatsapp['agent']['label'] }}</span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-[auto,1fr] gap-4 items-start">
                    {{-- QR untuk dipindai dari HP nomor pengirim --}}
                    <div x-show="agent.qr_svg" x-cloak class="bg-white p-2 rounded-lg w-max mx-auto md:mx-0" x-html="agent.qr_svg"></div>

                    <div class="space-y-2 text-sm min-w-0">
                        <template x-if="agent.state === 'qr'">
                            <div class="text-slate-300 space-y-1">
                                <p class="font-semibold text-white">Scan QR ini dari HP nomor pengirim</p>
                                <p>Buka WhatsApp → <b>Perangkat tertaut</b> → <b>Tautkan perangkat</b>, lalu arahkan kamera ke QR. QR berganti otomatis tiap beberapa detik.</p>
                            </div>
                        </template>
                        <template x-if="agent.state === 'connected'">
                            <p class="text-slate-300">Mengirim dari <b class="text-white" x-text="agent.phone"></b><span x-show="agent.name"> (<span x-text="agent.name"></span>)</span> · <span x-text="agent.groups"></span> grup</p>
                        </template>
                        <template x-if="agent.state === 'offline'">
                            <div class="text-slate-300 space-y-1">
                                <p>Agen WhatsApp belum berjalan atau tidak bisa menghubungi WMS. Jalankan sekali di server/PC toko (folder <code class="text-cyan-300">whatsapp-agent</code>):</p>
                                <code class="block text-xs text-cyan-300 bg-slate-950/60 rounded p-2 break-all">npm install &amp;&amp; npm run setup &amp;&amp; npm start</code>
                                <p class="text-xs text-slate-500">Setelah itu QR muncul di sini. Panduan lengkap: <code>whatsapp-agent/README.md</code>.</p>
                            </div>
                        </template>
                        <template x-if="agent.state === 'connecting' || agent.state === 'logged_out'">
                            <p class="text-slate-300">Menyiapkan koneksi. QR akan muncul di sini dalam beberapa detik.</p>
                        </template>
                        <p class="text-xs text-slate-500">
                            Terakhir melapor: <span x-text="agent.seen"></span>
                            <span x-show="agent.memory_mb"> · memori agen <span x-text="agent.memory_mb"></span> MB</span>
                            <span x-show="agent.pending"> · perintah <b x-text="agent.pending"></b> menunggu diambil agen</span>
                        </p>
                        <div class="flex flex-wrap gap-2 pt-1">
                            <form method="POST" action="{{ route('settings.whatsapp.agent.command') }}" x-show="agent.state === 'connected'"
                                  onsubmit="return confirm('Putuskan nomor pengirim ini? Setelah itu scan QR baru, bisa dengan nomor lain.')">
                                @csrf
                                <input type="hidden" name="command" value="logout">
                                <button type="submit" class="px-3 py-2 bg-slate-800 hover:bg-slate-700 text-red-300 text-xs font-semibold rounded-lg border border-slate-700">Putuskan / ganti nomor</button>
                            </form>
                            <form method="POST" action="{{ route('settings.whatsapp.agent.command') }}" x-show="agent.state === 'connected'">
                                @csrf
                                <input type="hidden" name="command" value="refresh_groups">
                                <button type="submit" class="px-3 py-2 bg-slate-800 hover:bg-slate-700 text-white text-xs font-semibold rounded-lg border border-slate-700">Muat ulang grup</button>
                            </form>
                            <form method="POST" action="{{ route('settings.whatsapp.agent.command') }}" x-show="agent.state !== 'offline'">
                                @csrf
                                <input type="hidden" name="command" value="restart">
                                <button type="submit" class="px-3 py-2 bg-slate-800 hover:bg-slate-700 text-white text-xs font-semibold rounded-lg border border-slate-700">Sambung ulang</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            <script>
                /** Status agen WhatsApp diperbarui tiap 4 detik selama halaman terbuka */
                function whatsAppAgent(initial, url) {
                    return {
                        agent: initial,
                        start() {
                            setInterval(async () => {
                                if (document.hidden) return;
                                try {
                                    const res = await fetch(url, { headers: { Accept: 'application/json' } });
                                    if (res.ok) this.agent = await res.json();
                                } catch (e) {}
                            }, 4000);
                        },
                    };
                }
            </script>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-5">
                <div class="p-4 bg-slate-900/60 border border-slate-700 rounded-xl">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                        <p class="text-sm font-semibold text-white">Penerima: {{ $whatsapp['members']->count() }} anggota</p>
                        <a href="{{ route('users.index') }}" class="text-xs font-semibold text-cyan-300 hover:text-cyan-200">Atur di Kelola User →</a>
                    </div>
                    @forelse ($whatsapp['members'] as $member)
                        <p class="text-sm text-slate-300">{{ $member->name }} <span class="text-slate-500">· {{ $member->role }} · {{ $member->whatsapp }}</span></p>
                    @empty
                        <p class="text-sm text-slate-400">Belum ada. Di Kelola User, isi No. WhatsApp anggota dan centang "Kirim notifikasi WhatsApp".</p>
                    @endforelse
                </div>
                <div class="p-4 bg-slate-900/60 border border-slate-700 rounded-xl">
                    <p class="text-sm font-semibold text-white mb-2">Antrean</p>
                    <div class="grid grid-cols-3 gap-2 text-center mb-3">
                        <div><p class="text-xl font-bold text-amber-300">{{ $whatsapp['counts']['PENDING'] ?? 0 }}</p><p class="text-xs text-slate-400">Menunggu</p></div>
                        <div><p class="text-xl font-bold text-emerald-300">{{ $whatsapp['counts']['SENT'] ?? 0 }}</p><p class="text-xs text-slate-400">Terkirim</p></div>
                        <div><p class="text-xl font-bold text-red-300">{{ $whatsapp['counts']['FAILED'] ?? 0 }}</p><p class="text-xs text-slate-400">Gagal</p></div>
                    </div>
                    <p class="text-xs text-slate-400">
                        Agen terakhir menghubungi WMS:
                        <span class="text-slate-200">{{ $whatsapp['seen_at'] ? $whatsapp['seen_at']->diffForHumans() . ' (' . $whatsapp['seen_at']->format('d/m H:i') . ')' : 'belum pernah' }}</span>
                    </p>
                </div>
            </div>

            <div class="mb-5 p-4 bg-slate-900/60 border border-slate-700 rounded-xl space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <p class="text-sm font-semibold text-white">Token agen WhatsApp</p>
                    <form method="POST" action="{{ route('settings.whatsapp.token') }}"
                          @if ($whatsapp['has_token']) onsubmit="return confirm('Buat token baru? Token lama di makro tidak berlaku lagi.')" @endif>
                        @csrf
                        <button type="submit" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-white text-sm font-semibold rounded-lg border border-slate-700 transition-all">
                            {{ $whatsapp['has_token'] ? 'Buat token baru' : 'Buat token' }}
                        </button>
                    </form>
                </div>
                @if (session('whatsapp_token'))
                    <div class="p-3 bg-emerald-500/10 border border-emerald-500/30 rounded-lg">
                        <p class="text-xs text-emerald-300 mb-1">Salin token ini ke agen sekarang. Token tidak ditampilkan lagi.</p>
                        <code class="block text-sm text-white break-all select-all">{{ session('whatsapp_token') }}</code>
                    </div>
                @elseif ($whatsapp['has_token'])
                    <p class="text-sm text-slate-400">Token sudah dibuat. Jika lupa, buat token baru lalu ganti di agen (npm run setup).</p>
                @else
                    <p class="text-sm text-slate-400">Belum ada token. Agen tidak bisa tersambung ke WMS sebelum token dibuat.</p>
                @endif
                <div class="text-xs text-slate-400 space-y-1">
                    <p>Header: <code class="text-cyan-300">Authorization: Bearer &lt;token&gt;</code></p>
                    <p>Ambil antrean: <code class="text-cyan-300 break-all">GET {{ route('api.whatsapp.queue') }}</code></p>
                    <p>Lapor terkirim: <code class="text-cyan-300 break-all">POST {{ url('/api/whatsapp/antrean/{id}/terkirim') }}</code></p>
                    <p>Lapor gagal: <code class="text-cyan-300 break-all">POST {{ url('/api/whatsapp/antrean/{id}/gagal') }}</code> dengan <code class="text-cyan-300">{"error": "alasan"}</code></p>
                </div>
            </div>

            <form method="POST" action="{{ route('settings.whatsapp') }}" class="space-y-4">
                @csrf
                @method('PUT')
                <div>
                    <label for="whatsapp_target" class="block text-sm font-medium text-slate-300 mb-2">Nomor tambahan (opsional)</label>
                    <input type="text" id="whatsapp_target" name="whatsapp_target" value="{{ old('whatsapp_target', $whatsapp['extra']) }}"
                        placeholder="Nomor di luar anggota, dipisah koma" class="w-full px-4 py-3 bg-slate-800 border border-slate-700 rounded-xl text-white placeholder-slate-500 focus:border-cyan-400 focus:outline-none transition-all"/>
                    @error('whatsapp_target')<p class="text-xs text-red-400 mt-1">{{ $message }}</p>@enderror
                </div>
                <label class="flex items-start gap-3 text-sm text-slate-300">
                    <input type="checkbox" name="po_auto_notify" value="1" @checked($whatsapp['po_notify'])
                        class="mt-0.5 w-4 h-4 rounded border-slate-600 bg-slate-800 text-cyan-500 focus:ring-cyan-500"/>
                    <span>Kirim notifikasi WhatsApp saat status PO berubah
                        <span class="block text-xs text-slate-500">Diajukan, disetujui, ditolak, mulai produksi, siap diambil, diterima, dan dibatalkan.</span>
                    </span>
                </label>
                <div class="flex flex-wrap justify-end gap-3">
                    @if ($whatsapp['members']->isNotEmpty() || $whatsapp['extra'])
                        <button type="submit" form="whatsapp-test" class="px-4 py-3 bg-slate-800 hover:bg-slate-700 text-cyan-300 text-sm font-semibold rounded-xl border border-cyan-500/40 transition-all">Kirim Tes</button>
                    @endif
                    <button type="submit" class="px-6 py-3 bg-gradient-to-r from-cyan-500 to-cyan-600 hover:from-cyan-400 hover:to-cyan-500 text-slate-900 font-bold rounded-xl shadow-lg shadow-cyan-500/25 transition-all">
                        Simpan
                    </button>
                </div>
            </form>
            <form id="whatsapp-test" method="POST" action="{{ route('settings.whatsapp.test') }}">@csrf</form>

            @if ($whatsapp['recent']->isNotEmpty())
                <div class="mt-5 pt-5 border-t border-slate-700/50">
                    <p class="text-sm font-semibold text-white mb-2">10 pesan terakhir</p>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left [&_td]:whitespace-nowrap">
                            <tbody class="divide-y divide-slate-800">
                                @foreach ($whatsapp['recent'] as $msg)
                                    <tr>
                                        <td class="py-2 pr-3 text-slate-400">{{ $msg->created_at->format('d/m H:i') }}</td>
                                        <td class="py-2 pr-3 text-slate-200">{{ $msg->recipient }}</td>
                                        <td class="py-2 pr-3">
                                            <span class="px-2 py-0.5 rounded text-xs font-semibold {{ ['SENT' => 'bg-emerald-500/15 text-emerald-300', 'FAILED' => 'bg-red-500/15 text-red-300'][$msg->status] ?? 'bg-amber-500/15 text-amber-300' }}">
                                                {{ ['SENT' => 'Terkirim', 'FAILED' => 'Gagal', 'PENDING' => 'Menunggu'][$msg->status] ?? $msg->status }}
                                            </span>
                                        </td>
                                        <td class="py-2 text-slate-400">{{ $msg->error ? \Illuminate\Support\Str::limit($msg->error, 60) : \Illuminate\Support\Str::limit(strtok($msg->body, "\n"), 50) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        <!-- Laporan Kiriman Harian -->
        <div id="laporan-harian" class="bg-gradient-to-br from-slate-800 to-slate-900 border border-slate-700/50 rounded-2xl p-6 shadow-xl">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
                <h3 class="text-lg font-semibold text-white">Laporan Kiriman Harian</h3>
                @if ($report['enabled'])
                    <span class="px-2 py-1 text-xs font-semibold rounded-lg bg-emerald-500/15 text-emerald-300">Aktif · Senin–Jumat {{ $report['time'] }} · Sabtu {{ $report['saturday_time'] }}</span>
                @else
                    <span class="px-2 py-1 text-xs font-semibold rounded-lg bg-slate-700 text-slate-300">Belum aktif</span>
                @endif
            </div>
            <p class="text-sm text-slate-400 mb-4">Ringkasan paket yang dikirim hari ini per ekspedisi (dipickup kurir atau drop sendiri), paket siap kirim yang belum diserahkan, dan order yang tertunda. Dikirim lewat agen WhatsApp yang sama, ke nomor pribadi atau grup WhatsApp.</p>

            @error('daily_report')
                <div class="mb-4 p-3 bg-red-500/10 border border-red-500/30 rounded-xl text-sm text-red-300">{{ $message }}</div>
            @enderror
            @unless ($whatsapp['has_token'])
                <div class="mb-4 p-3 bg-amber-500/10 border border-amber-500/30 rounded-xl text-sm text-amber-300">Buat token makro di bagian Notifikasi WhatsApp dulu, supaya laporan bisa dikirim.</div>
            @endunless

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                <form method="POST" action="{{ route('settings.daily-report') }}" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <label class="flex items-start gap-3 text-sm text-slate-300">
                        <input type="checkbox" name="daily_report_enabled" value="1" @checked(old('daily_report_enabled', $report['enabled']))
                            class="mt-0.5 w-4 h-4 rounded border-slate-600 bg-slate-800 text-cyan-500 focus:ring-cyan-500"/>
                        <span>Kirim laporan otomatis setiap hari</span>
                    </label>
                    <div>
                        <div class="flex flex-wrap gap-4">
                            <div>
                                <label for="daily_report_time" class="block text-sm font-medium text-slate-300 mb-2">Jam kirim Senin–Jumat</label>
                                <input type="time" id="daily_report_time" name="daily_report_time" value="{{ old('daily_report_time', $report['time']) }}" required
                                    class="px-4 py-3 bg-slate-800 border border-slate-700 rounded-xl text-white focus:border-cyan-400 focus:outline-none"/>
                            </div>
                            <div>
                                <label for="daily_report_time_saturday" class="block text-sm font-medium text-slate-300 mb-2">Jam kirim Sabtu</label>
                                <input type="time" id="daily_report_time_saturday" name="daily_report_time_saturday" value="{{ old('daily_report_time_saturday', $report['saturday_time']) }}" required
                                    class="px-4 py-3 bg-slate-800 border border-slate-700 rounded-xl text-white focus:border-cyan-400 focus:outline-none"/>
                            </div>
                        </div>
                        <p class="text-xs text-slate-500 mt-1">Bawaan 16:45 (Sabtu 14:45), 15 menit sebelum jam potong batas kirim. Hari Minggu memakai jam Senin–Jumat.</p>
                        @error('daily_report_time')<p class="text-xs text-red-400 mt-1">{{ $message }}</p>@enderror
                        @error('daily_report_time_saturday')<p class="text-xs text-red-400 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="daily_report_targets" class="block text-sm font-medium text-slate-300 mb-2">Penerima (satu per baris)</label>
                        <textarea id="daily_report_targets" name="daily_report_targets" rows="4"
                            placeholder="081234567890&#10;Gudang Jersic"
                            class="w-full px-4 py-3 bg-slate-800 border border-slate-700 rounded-xl text-white placeholder-slate-500 focus:border-cyan-400 focus:outline-none font-mono text-sm">{{ old('daily_report_targets', $report['targets']) }}</textarea>
                        <p class="text-xs text-slate-500 mt-1">Nomor pribadi (08xx), atau nama grup WhatsApp persis seperti di aplikasi. Nomor pengirim harus sudah jadi anggota grup itu.</p>
                        @if ($report['groups'])
                            <div class="flex gap-2 mt-2" x-data="{ group: '' }">
                                <select x-model="group" aria-label="Pilih grup WhatsApp"
                                    class="flex-1 min-w-0 px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-sm text-white focus:border-cyan-400 focus:outline-none">
                                    <option value="">Pilih grup dari nomor pengirim…</option>
                                    @foreach ($report['groups'] as $group)
                                        <option value="{{ $group }}">{{ $group }}</option>
                                    @endforeach
                                </select>
                                <button type="button" :disabled="!group"
                                    @click="const t = document.getElementById('daily_report_targets'); const lines = t.value.split(/\r?\n/).map(l => l.trim()).filter(Boolean); if (!lines.includes(group)) lines.push(group); t.value = lines.join('\n'); group = ''"
                                    class="px-3 py-2 bg-slate-800 hover:bg-slate-700 disabled:opacity-40 text-cyan-300 text-sm font-semibold rounded-lg border border-slate-700">Tambah</button>
                            </div>
                        @endif
                        @error('daily_report_targets')<p class="text-xs text-red-400 mt-1">{{ $message }}</p>@enderror
                        @if ($report['parsed'])
                            <div class="flex flex-wrap gap-1 mt-2">
                                @foreach ($report['parsed'] as $target)
                                    <span class="px-2 py-0.5 rounded text-xs {{ $target['type'] === 'grup' ? 'bg-violet-500/15 text-violet-300' : 'bg-cyan-500/15 text-cyan-300' }}">{{ $target['type'] === 'grup' ? 'Grup' : 'Nomor' }}: {{ $target['to'] }}</span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                    <div class="flex flex-wrap justify-end gap-3">
                        @if ($report['parsed'])
                            <button type="submit" form="daily-report-test" class="px-4 py-3 bg-slate-800 hover:bg-slate-700 text-cyan-300 text-sm font-semibold rounded-xl border border-cyan-500/40 transition-all">Kirim uji sekarang</button>
                        @endif
                        <button type="submit" class="px-6 py-3 bg-gradient-to-r from-cyan-500 to-cyan-600 hover:from-cyan-400 hover:to-cyan-500 text-slate-900 font-bold rounded-xl shadow-lg shadow-cyan-500/25 transition-all">Simpan</button>
                    </div>
                </form>

                <div class="p-4 bg-slate-900/60 border border-slate-700 rounded-xl min-w-0">
                    <p class="text-sm font-semibold text-white mb-2">Contoh isi laporan (data saat ini)</p>
                    <pre class="text-xs text-slate-300 whitespace-pre-wrap break-words font-sans">{{ $report['preview'] }}</pre>
                </div>
            </div>

            <form id="daily-report-test" method="POST" action="{{ route('settings.daily-report.test') }}">@csrf</form>

            <div class="mt-5 pt-5 border-t border-slate-700/50">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                    <p class="text-sm font-semibold text-white">Jadwal otomatis WhatsApp</p>
                    @if ($report['schedule']['cron_active'])
                        <span class="px-2 py-0.5 rounded text-xs font-semibold bg-emerald-500/15 text-emerald-300">Cron server aktif</span>
                    @elseif ($whatsapp['agent']['state'] === 'connected')
                        <span class="px-2 py-0.5 rounded text-xs font-semibold bg-emerald-500/15 text-emerald-300">Dijalankan agen WhatsApp</span>
                    @else
                        <span class="px-2 py-0.5 rounded text-xs font-semibold bg-amber-500/15 text-amber-300">Menunggu agen tersambung</span>
                    @endif
                </div>
                <p class="text-xs text-slate-500 mb-3">Terkirim sendiri pada jamnya, sekali sehari, selama agen WhatsApp tersambung (atau cron server berjalan). Tidak perlu klik Kirim uji.
                    @unless ($report['schedule']['cron_active'])
                        Cron server {{ $report['schedule']['cron_seen_at'] ? 'terakhir jalan ' . $report['schedule']['cron_seen_at']->format('d/m H:i') : 'belum pernah jalan' }}; jadwal tetap jalan lewat agen.
                    @endunless
                </p>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm text-left">
                        <tbody class="divide-y divide-slate-800">
                            @foreach ($report['schedule']['jobs'] as $job)
                                <tr>
                                    <td class="py-2 pr-3 text-slate-200 whitespace-nowrap">{{ $job['label'] }}</td>
                                    <td class="py-2 pr-3 text-slate-400 whitespace-nowrap">{{ $job['time'] }}</td>
                                    <td class="py-2 text-slate-400">
                                        @if ($job['last_at'])
                                            <span class="{{ $job['failed'] ? 'text-red-300' : 'text-slate-300' }}">{{ $job['last_at']->format('d/m H:i') }} · {{ $job['result'] }}</span>
                                            <span class="text-slate-500">(dipicu {{ $job['trigger'] }})</span>
                                        @else
                                            Belum pernah jalan otomatis
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-5 pt-5 border-t border-slate-700/50">
                <p class="text-sm font-semibold text-white mb-2">Log pengiriman laporan</p>
                @if ($report['log']->isEmpty())
                    <p class="text-sm text-slate-500">Belum pernah dikirim.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm text-left [&_td]:whitespace-nowrap">
                            <tbody class="divide-y divide-slate-800">
                                @foreach ($report['log'] as $msg)
                                    <tr>
                                        <td class="py-2 pr-3 text-slate-400">{{ $msg->created_at->format('d/m H:i') }}</td>
                                        <td class="py-2 pr-3 text-slate-200">{{ $msg->recipient }}</td>
                                        <td class="py-2 pr-3">
                                            <span class="px-2 py-0.5 rounded text-xs font-semibold {{ ['SENT' => 'bg-emerald-500/15 text-emerald-300', 'FAILED' => 'bg-red-500/15 text-red-300'][$msg->status] ?? 'bg-amber-500/15 text-amber-300' }}">
                                                {{ ['SENT' => 'Terkirim', 'FAILED' => 'Gagal', 'PENDING' => 'Menunggu'][$msg->status] ?? $msg->status }}
                                            </span>
                                        </td>
                                        <td class="py-2 text-slate-400">{{ $msg->sent_at?->format('d/m H:i') ?? ($msg->error ? \Illuminate\Support\Str::limit($msg->error, 60) : '') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <!-- Cron server & backup -->
        @php($cron = $report['schedule'])
        <div class="bg-gradient-to-br from-slate-800 to-slate-900 border border-slate-700/50 rounded-2xl p-6 shadow-xl min-w-0">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
                <h3 class="text-lg font-semibold text-white">Cron Server &amp; Backup</h3>
                @if ($cron['cron_active'])
                    <span class="px-2 py-0.5 rounded text-xs font-semibold bg-emerald-500/15 text-emerald-300">Cron aktif</span>
                @else
                    <span class="px-2 py-0.5 rounded text-xs font-semibold bg-amber-500/15 text-amber-300">Cron belum jalan</span>
                @endif
            </div>
            <p class="text-sm text-slate-400 mb-4">Cron menjalankan backup database dan jadwal WhatsApp walau agen WhatsApp sedang mati. Pesan yang dibuat saat agen mati menunggu di antrean dan terkirim begitu agen tersambung lagi.</p>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4">
                <div class="p-4 bg-slate-900/50 rounded-xl border border-slate-700/50 min-w-0">
                    <p class="text-xs text-slate-400 mb-1">Cron terakhir jalan</p>
                    <p class="text-sm font-semibold {{ $cron['cron_active'] ? 'text-white' : 'text-amber-300' }}">
                        {{ $cron['cron_seen_at'] ? $cron['cron_seen_at']->format('d/m/Y H:i') : 'Belum pernah' }}
                    </p>
                </div>
                <div class="p-4 bg-slate-900/50 rounded-xl border border-slate-700/50 min-w-0">
                    <p class="text-xs text-slate-400 mb-1">Backup database terbaru (tiap hari mulai {{ $backup['time'] }})</p>
                    <p class="text-sm font-semibold {{ $backup['stale'] ? 'text-amber-300' : 'text-white' }}">
                        {{ $backup['newest_at'] ? $backup['newest_at']->format('d/m/Y H:i') . ' · ' . $backup['newest_size'] : 'Belum ada file backup' }}
                    </p>
                    @if ($backup['last_at'])
                        <p class="text-xs mt-1 break-words {{ $backup['failed'] ? 'text-red-300' : 'text-slate-500' }}">Percobaan terakhir {{ $backup['last_at']->format('d/m H:i') }}: {{ $backup['result'] }}</p>
                    @endif
                </div>
            </div>

            @unless ($cron['cron_active'])
                <p class="text-sm text-slate-300 mb-2">Pasang satu baris ini di crontab server (lewat SSH: <code class="text-cyan-300">crontab -e</code>, atau menu Cron Jobs di cPanel), dengan user yang menjalankan aplikasi:</p>
                <pre class="text-xs text-cyan-300 bg-slate-950/60 border border-slate-700 rounded-lg p-3 whitespace-pre-wrap break-all select-all">* * * * * cd {{ escapeshellarg(base_path()) }} &amp;&amp; php artisan schedule:run &gt;&gt; /dev/null 2&gt;&amp;1</pre>
                <p class="text-xs text-slate-500 mt-2">Setelah dipasang, status di atas berubah menjadi Cron aktif dalam 1 sampai 2 menit.</p>
            @endunless
        </div>

        <!-- System Maintenance -->
        <div class="bg-gradient-to-br from-red-900/20 to-slate-900 border border-red-500/30 rounded-2xl p-6 shadow-xl">
            <h3 class="text-lg font-semibold text-white mb-4 flex items-center gap-2">
                <svg class="w-5 h-5 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                Zona Berbahaya
            </h3>
            <p class="text-sm text-slate-400 mb-4">Tindakan di bawah ini tidak dapat dibatalkan. Harap berhati-hati.</p>
            <div class="flex gap-3">
                <form method="POST" action="{{ route('settings.clear-cache') }}" onsubmit="return confirm('Yakin ingin clear cache?')">
                    @csrf
                    <button type="submit" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-white text-sm font-semibold rounded-lg border border-slate-700 transition-all">
                        Clear Cache
                    </button>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>