<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3 sm:gap-4 min-w-0">
            <a href="{{ route('gudang.outbound.import') }}" title="Kembali" class="shrink-0 px-3 sm:px-4 py-2 bg-slate-800 hover:bg-slate-700 text-white text-sm font-semibold rounded-xl transition flex items-center gap-2 border border-slate-700">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                <span class="hidden sm:inline">Ganti file</span>
            </a>
            <div class="min-w-0">
                <h2 class="font-semibold text-lg sm:text-xl text-white leading-tight">Pratinjau Import</h2>
                <p class="hidden sm:block text-sm text-slate-400 mt-1 truncate">{{ $fileName }}</p>
            </div>
        </div>
    </x-slot>

    @php
        $ready = collect($orders)->where('importable', true);
        $updates = collect($orders)->where('updatable', true);
        $resiFills = collect($orders)->filter(fn ($o) => !empty($o['resi_fill']));
        $blocked = collect($orders)->where('importable', false)->where('updatable', false)
            ->reject(fn ($o) => ($o['action'] ?? null) === 'resi');
        // Pesanan baru tanpa resi: biasanya diekspor saat status BigSeller masih Menunggu Diproses
        $noResi = $ready->filter(fn ($o) => blank($o['tracking_number'] ?? null));
        $samples = $ready->where('order_type', \App\Models\Order::TYPE_SAMPLE);
        $cards = 3 + ($updates->isNotEmpty() ? 1 : 0) + ($resiFills->isNotEmpty() ? 1 : 0);
    @endphp

    <div class="space-y-6">
        @if (!empty($flash['success']))
            <div class="p-3 bg-emerald-900/30 border border-emerald-500/50 text-emerald-400 rounded-lg text-sm">{{ $flash['success'] }}</div>
        @endif
        @if (!empty($flash['error']))
            <div class="p-3 bg-red-900/30 border border-red-500/50 text-red-400 rounded-lg text-sm">{{ $flash['error'] }}</div>
        @endif
        @if ($errors->any())
            <div class="p-3 bg-red-900/30 border border-red-500/50 text-red-400 rounded-lg text-sm">{{ $errors->first() }}</div>
        @endif

        <div class="grid grid-cols-1 {{ $cards >= 4 ? 'sm:grid-cols-4' : 'sm:grid-cols-3' }} gap-3">
            <div class="bg-slate-900 border border-slate-800 rounded-xl p-4">
                <p class="text-xs text-slate-400 mb-1">Pesanan di file</p>
                <p class="text-2xl font-bold text-white">{{ count($orders) }}</p>
            </div>
            <div class="bg-slate-900 border border-slate-800 rounded-xl p-4">
                <p class="text-xs text-emerald-400 mb-1">Siap diimpor</p>
                <p class="text-2xl font-bold text-emerald-400">{{ $ready->count() }}</p>
                <p class="text-xs text-slate-500">{{ number_format($ready->sum(fn ($o) => collect($o['items'])->sum('qty'))) }} pcs</p>
                @if ($samples->isNotEmpty())
                    <p class="text-xs text-fuchsia-300 mt-1">{{ $ready->count() - $samples->count() }} customer · {{ $samples->count() }} sample affiliate</p>
                @endif
            </div>
            @if ($updates->isNotEmpty())
                <div class="bg-slate-900 border border-amber-500/40 rounded-xl p-4">
                    <p class="text-xs text-amber-400 mb-1">Sudah ada, berubah</p>
                    <p class="text-2xl font-bold text-amber-400">{{ $updates->count() }}</p>
                    <p class="text-xs text-slate-500">ganti item / batal</p>
                </div>
            @endif
            @if ($resiFills->isNotEmpty())
                <div class="bg-slate-900 border border-cyan-500/40 rounded-xl p-4">
                    <p class="text-xs text-cyan-400 mb-1">Resi diisi otomatis</p>
                    <p class="text-2xl font-bold text-cyan-400">{{ $resiFills->count() }}</p>
                    <p class="text-xs text-slate-500">pesanan lama yang resinya kosong</p>
                </div>
            @endif
            <div class="bg-slate-900 border border-slate-800 rounded-xl p-4">
                <p class="text-xs text-red-400 mb-1">Dilewati</p>
                <p class="text-2xl font-bold {{ $blocked->count() ? 'text-red-400' : 'text-white' }}">{{ $blocked->count() }}</p>
            </div>
        </div>

        @if ($noResi->isNotEmpty())
            <div class="p-4 rounded-xl bg-amber-900/20 border border-amber-500/40 text-sm text-amber-200 space-y-1">
                <p class="font-semibold">{{ $noResi->count() === $ready->count() ? 'Semua' : $noResi->count() }} pesanan baru di file ini belum punya resi.</p>
                <p>File diekspor sebelum BigSeller mengeluarkan resi (status masih Menunggu Diproses). Supaya resi ikut terisi dalam sekali import, proses dulu pesanannya di BigSeller sampai resinya keluar, lalu ekspor dari tab <span class="font-semibold">Menunggu Dicetak</span>.</p>
                <p class="text-xs text-amber-300/80">Kalau tetap diimpor sekarang, resinya bisa diisi nanti lewat <span class="font-semibold">Isi resi dari file</span> di layar packing gabungan.</p>
            </div>
        @endif

        @if ($ready->isNotEmpty() || $updates->isNotEmpty() || $resiFills->isNotEmpty())
            <form method="POST" action="{{ route('gudang.outbound.import.store') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">

                @if ($updates->isNotEmpty())
                    <div class="bg-slate-900 border border-amber-500/40 rounded-xl p-4 sm:p-5 space-y-4">
                        <div>
                            <h3 class="text-base font-semibold text-white">Pesanan yang sudah ada tapi berubah ({{ $updates->count() }})</h3>
                            <p class="text-sm text-slate-400 mt-1">Misalnya pembeli ganti produk setelah checkout, atau pesanan dibatalkan di marketplace. Centang yang ingin diterapkan; yang tidak dicentang dibiarkan seperti sekarang.</p>
                        </div>
                        <div class="divide-y divide-slate-800">
                            @foreach ($updates as $order)
                                @php $locked = $order['existing']['in_process'] && !$canChangeInProcess; @endphp
                                <label class="py-3 flex items-start gap-3 {{ $locked ? 'opacity-60' : 'cursor-pointer' }}">
                                    <input type="checkbox" name="apply[]" value="{{ $order['order_number'] }}" @disabled($locked)
                                           class="mt-1 rounded border-slate-600 bg-slate-800 text-amber-500 focus:ring-amber-500">
                                    <span class="min-w-0 flex-1 text-sm space-y-1">
                                        <span class="flex flex-wrap items-center gap-2">
                                            <a href="{{ route('gudang.outbound.show', $order['existing']['id']) }}" target="_blank" class="font-mono font-bold text-cyan-400 hover:underline">{{ $order['order_number'] }}</a>
                                            <span class="text-xs px-2 py-0.5 rounded-full bg-slate-800 text-slate-300">{{ $order['existing']['status_label'] }}</span>
                                            <span class="text-xs font-semibold {{ $order['action'] === 'cancel' ? 'text-red-400' : 'text-amber-300' }}">{{ $order['action'] === 'cancel' ? 'Batalkan di WMS' : 'Ganti item' }}</span>
                                        </span>
                                        @if ($order['action'] === 'change')
                                            <span class="block font-mono text-xs text-slate-300 break-all">{{ $order['change']['text'] }}</span>
                                        @endif
                                        @foreach ($order['warnings'] as $warning)
                                            <span class="block text-xs text-amber-400">{{ $warning }}</span>
                                        @endforeach
                                        @if ($locked)
                                            <span class="block text-xs text-red-400">Sudah mulai diproses: hanya Owner, Supervisor, atau Admin Gudang yang bisa menerapkannya.</span>
                                        @endif
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="bg-slate-900 border border-slate-800 rounded-xl p-4 flex flex-col sm:flex-row sm:items-center gap-4 sm:justify-between">
                    @if ($ready->isNotEmpty())
                        <label class="flex items-start gap-3 text-sm text-slate-300">
                            <input type="checkbox" name="confirm_now" value="1" checked class="mt-0.5 rounded border-slate-600 bg-slate-800 text-cyan-500 focus:ring-cyan-500">
                            <span>Langsung konfirmasi, jadi pesanan masuk ke daftar picking.<br><span class="text-xs text-slate-500">Hapus centang jika ingin memeriksanya dulu di Outbound.</span></span>
                        </label>
                    @else
                        <p class="text-sm text-slate-400">Tidak ada pesanan baru di file ini.{{ $resiFills->isNotEmpty() ? ' Resi ' . $resiFills->count() . ' pesanan lama akan diisi otomatis.' : '' }}</p>
                    @endif
                    <button type="submit" class="shrink-0 px-6 py-2.5 bg-emerald-600 hover:bg-emerald-500 text-on-accent text-sm font-semibold rounded-lg transition">
                        @if ($ready->isNotEmpty())
                            {{ 'Import ' . $ready->count() . ' pesanan' . ($updates->isNotEmpty() ? ' + terapkan yang dicentang' : '') }}
                        @elseif ($updates->isNotEmpty())
                            Terapkan yang dicentang{{ $resiFills->isNotEmpty() ? ' + isi resi' : '' }}
                        @else
                            Isi {{ $resiFills->count() }} resi
                        @endif
                    </button>
                </div>
            </form>
        @else
            <div class="p-4 bg-amber-900/20 border border-amber-500/40 text-amber-300 rounded-xl text-sm">
                Tidak ada pesanan yang bisa diimpor. Periksa alasan di bawah, perbaiki datanya, lalu upload ulang.
            </div>
        @endif

        @if ($unknown->isNotEmpty())
            <div class="bg-slate-900 border border-amber-500/40 rounded-xl p-4 sm:p-5 space-y-4">
                <div>
                    <h3 class="text-base font-semibold text-white">SKU belum dikenal ({{ $unknown->count() }})</h3>
                    <p class="text-sm text-slate-400 mt-1">
                        @if ($canMap)
                            Kode SKU di marketplace berbeda dengan Master SKU? Pilih SKU gudang yang sama, lalu simpan. Pemetaan diingat, jadi import berikutnya langsung dikenali.
                        @else
                            Minta Owner, Supervisor, atau Admin Gudang memetakan SKU ini ke SKU gudang, atau menambahkannya di Master SKU.
                        @endif
                    </p>
                    @if ($canMap)
                        <p class="text-xs text-slate-500 mt-1">Yang belum dipetakan tetap tercatat di <a href="{{ route('blocked-skus.index') }}" class="text-cyan-400 underline">SKU Terhambat</a>.</p>
                    @endif
                </div>

                @if ($canMap)
                    <form method="POST" action="{{ route('gudang.outbound.import.map') }}" class="space-y-3">
                        @csrf
                        <input type="hidden" name="token" value="{{ $token }}">
                        <datalist id="sku-options">
                            @foreach ($skuOptions as $option)
                                <option value="{{ $option->sku }} — {{ $option->product_name }} {{ $option->size }}"></option>
                            @endforeach
                        </datalist>
                        <div class="divide-y divide-slate-800">
                            @foreach ($unknown as $i => $item)
                                <div class="py-3 grid grid-cols-1 sm:grid-cols-2 gap-2 sm:gap-4 sm:items-center">
                                    <div class="min-w-0">
                                        <p class="font-mono text-sm text-amber-300 break-all">{{ $item['sku'] }}</p>
                                        <p class="text-xs text-slate-500 truncate">{{ $item['name'] }}</p>
                                    </div>
                                    <div>
                                        <input type="hidden" name="map[{{ $i }}][alias]" value="{{ $item['sku'] }}">
                                        <label for="map-{{ $i }}" class="sr-only">SKU gudang untuk {{ $item['sku'] }}</label>
                                        <input id="map-{{ $i }}" type="text" name="map[{{ $i }}][sku]" list="sku-options" value="{{ $item['suggest'] }}"
                                               placeholder="Ketik kode atau nama produk" autocomplete="off"
                                               class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white placeholder-slate-500 focus:border-cyan-500 focus:ring-cyan-500">
                                        @if ($item['suggest'])
                                            <p class="text-xs text-cyan-400 mt-1">Saran otomatis, periksa dulu sebelum menyimpan.</p>
                                        @elseif ($canCreateSku)
                                            <p class="text-xs text-slate-400 mt-1">Produk ini belum ada di gudang?
                                                <a href="{{ route('master-skus.create', ['kode' => $item['sku'], 'nama' => $item['name'], 'kembali' => route('gudang.outbound.import.show', $token, false)]) }}"
                                                   class="text-cyan-400 hover:text-cyan-300 font-semibold underline">Buat SKU baru</a>
                                            </p>
                                        @else
                                            <p class="text-xs text-slate-500 mt-1">Belum ada di gudang? Minta Owner/Supervisor membuat SKU baru.</p>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <div class="flex flex-col sm:flex-row sm:items-center gap-3 sm:justify-between">
                            <p class="text-xs text-slate-500">Yang dikosongkan dilewati. Owner dan Supervisor bisa mengubahnya di Master Data → Pemetaan SKU.</p>
                            <button type="submit" class="shrink-0 px-5 py-2.5 bg-cyan-600 hover:bg-cyan-500 text-on-accent text-sm font-semibold rounded-lg transition">Simpan pemetaan dan periksa ulang</button>
                        </div>
                    </form>
                @endif
            </div>
        @endif

        <div class="bg-slate-900 border border-slate-800 rounded-xl shadow-xl overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="text-xs text-slate-400 uppercase bg-slate-800/50 border-b border-slate-700">
                        <tr>
                            <th class="py-3 px-4">Pesanan</th>
                            <th class="py-3 px-4">Penerima</th>
                            <th class="py-3 px-4">Barang</th>
                            <th class="py-3 px-4">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800">
                        @foreach (collect($orders)->sortBy(fn ($o) => $o['importable'] ? 2 : (!empty($o['updatable']) || ($o['action'] ?? null) === 'resi' ? 1 : 0)) as $order)
                            @php $ok = $order['importable'] || !empty($order['updatable']) || ($order['action'] ?? null) === 'resi'; @endphp
                            <tr class="align-top {{ $ok ? '' : 'bg-red-950/20' }}">
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <p class="font-mono font-bold {{ $ok ? 'text-cyan-400' : 'text-slate-400' }}">{{ $order['order_number'] }}</p>
                                    <p class="text-xs text-slate-500">{{ $order['marketplace'] }}</p>
                                    <x-order-type-badge :order="$order" class="mt-1" />
                                    @if (!empty($order['sample_reason']))
                                        <p class="text-[11px] text-fuchsia-300/80 whitespace-normal max-w-[16rem]">{{ $order['sample_reason'] }}</p>
                                    @endif
                                    @if ($order['tracking_number'])
                                        <p class="text-xs text-slate-500">{{ $order['courier'] }} · {{ $order['tracking_number'] }}</p>
                                    @endif
                                    @if (($order['action'] ?? null) === 'create' && !empty($order['deadline']))
                                        <p class="text-xs text-slate-400">Batas kirim: {{ \Carbon\Carbon::parse($order['deadline'])->translatedFormat('D, d M Y') }}</p>
                                    @endif
                                </td>
                                <td class="py-3 px-4 text-slate-300 min-w-[10rem]">
                                    <p>{{ $order['customer_name'] }}</p>
                                    @if ($order['buyer'])
                                        <p class="text-xs text-slate-500">{{ $order['buyer'] }}</p>
                                    @endif
                                </td>
                                <td class="py-3 px-4 min-w-[14rem]">
                                    @foreach ($order['items'] as $item)
                                        <p class="text-slate-300"><span class="font-mono text-xs">{{ $item['sku'] }}</span> <span class="font-bold text-white">×{{ $item['qty'] }}</span></p>
                                        @if (!empty($item['mapped_from']))
                                            <p class="text-xs text-slate-500">dari {{ implode(', ', array_unique($item['mapped_from'])) }}</p>
                                        @endif
                                    @endforeach
                                </td>
                                <td class="py-3 px-4 min-w-[12rem] text-xs space-y-1">
                                    @forelse ($order['problems'] as $problem)
                                        <p class="text-red-400">{{ $problem }}</p>
                                    @empty
                                        @if (($order['action'] ?? null) === 'change')
                                            <p class="text-amber-300">Sudah ada, item berubah. Centang di atas untuk mengganti.</p>
                                        @elseif (($order['action'] ?? null) === 'cancel')
                                            <p class="text-amber-300">Sudah ada, dibatalkan di marketplace. Centang di atas untuk membatalkan.</p>
                                        @elseif (($order['action'] ?? null) === 'resi')
                                            <p class="text-cyan-300">Sudah ada. Resi {{ $order['resi_fill'] }} diisi otomatis, jadi tidak perlu di-scan lagi saat packing.</p>
                                        @else
                                            <p class="text-emerald-400">Siap diimpor</p>
                                        @endif
                                    @endforelse
                                    @if (!empty($order['resi_fill']) && ($order['action'] ?? null) !== 'resi')
                                        <p class="text-cyan-300">Resi {{ $order['resi_fill'] }} diisi otomatis.</p>
                                    @endif
                                    @foreach ($order['warnings'] as $warning)
                                        <p class="text-amber-400">{{ $warning }}</p>
                                    @endforeach
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-app-layout>
