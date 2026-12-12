<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-4">
            <a href="{{ route('po.show', $po->id) }}" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-white text-sm font-semibold rounded-xl transition-all border border-slate-700">← Kembali</a>
            <div>
                <h2 class="font-semibold text-xl text-white leading-tight">Buka Kembali PO: {{ $po->po_number }}</h2>
                <p class="text-sm text-slate-400 mt-1">{{ $po->supplier_name }} · {{ $po->status_label }} · untuk PO yang terlanjur selesai padahal barangnya belum lengkap</p>
            </div>
        </div>
    </x-slot>

    @php
        $initial = [
            'lines' => $po->items->map(fn ($i) => [
                'sku' => $i->sku,
                'name' => trim(($i->masterSku?->product_name ?? '') . ' ' . ($i->masterSku?->size ?? '')),
                'ordered' => (int) $i->qty_ordered,
                'received' => (int) $i->qty_received,
                'receipts' => $receiptsByItem[$i->id] ?? [],
            ])->values(),
            'newReceived' => $po->items->mapWithKeys(fn ($i) => [$i->sku => (int) old('received.' . $i->sku, $i->qty_received)]),
            'newOrdered' => $po->items->mapWithKeys(fn ($i) => [$i->sku => (int) old('ordered.' . $i->sku, $i->qty_ordered)]),
            'reason' => (string) old('reason'),
            'returnOrders' => (bool) old('return_orders', true),
            'reviewing' => $errors->has('final_check'),
            'checked' => false,
        ];
    @endphp

    <div class="max-w-5xl mx-auto space-y-6" x-data="{ ...@js($initial),
        rec(l) { return parseInt(this.newReceived[l.sku]) || 0; },
        ord(l) { return parseInt(this.newOrdered[l.sku]) || 0; },
        remaining(l) { return this.ord(l) - this.rec(l); },
        excess(l) { return l.received - this.rec(l); },
        changed() { return this.lines.filter(l => this.rec(l) !== l.received || this.ord(l) !== l.ordered); },
        invalid() { return this.lines.filter(l => this.rec(l) < 0 || this.rec(l) > l.received || this.ord(l) < Math.max(1, this.rec(l))); },
        stillComplete() { return this.lines.every(l => this.remaining(l) <= 0); },
        totalRemaining() { return this.lines.reduce((t, l) => t + Math.max(0, this.remaining(l)), 0); },
        reversal(l) { let left = this.excess(l); const out = []; for (const r of l.receipts) { if (left <= 0) break; const take = Math.min(left, r.qty); out.push(r.receipt + ' di ' + r.bin + ' −' + take); left -= take; } return out.join(', ') || '-'; },
        review() { if (!this.$refs.form.reportValidity()) return; this.reviewing = true; this.checked = false; this.$nextTick(() => this.$refs.summary.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' })); } }">

        @if ($errors->any())
            <div class="p-4 bg-red-900/30 border border-red-500/50 text-red-400 rounded-xl">
                <ul class="text-sm space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="p-4 bg-slate-900 border border-slate-800 rounded-2xl text-sm text-slate-300 space-y-1">
            <p>Pakai ini jika PO ditandai <b>Sudah Diterima</b> karena info dari bagian penerimaan salah, padahal barangnya belum lengkap.</p>
            <ul class="list-disc pl-5 text-slate-400 space-y-1">
                <li><b class="text-slate-300">Diterima benar</b>: jumlah yang benar-benar datang. Jika lebih kecil dari sekarang, kelebihannya dikurangi dari stok di rak dan dari penerimaan terakhir dulu.</li>
                <li><b class="text-slate-300">Dipesan benar</b>: naikkan jika qty PO sempat dikecilkan padahal sisanya masih akan dikirim supplier.</li>
                <li>Setelah disimpan, PO kembali <b class="text-slate-300">Diterima Sebagian</b> dan sisa barang bisa diterima lagi lewat Inbound.</li>
            </ul>
        </div>

        <form method="POST" action="{{ route('po.reopen', $po->id) }}" x-ref="form" class="space-y-6">
            @csrf @method('PUT')

            <div class="bg-slate-900 border border-slate-800 rounded-2xl overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-xs text-slate-400 border-b border-slate-800 bg-slate-800/30">
                                <th class="text-left py-3 px-4">SKU</th>
                                <th class="text-left py-3 px-4">Produk</th>
                                <th class="text-right py-3 px-4">Dipesan / Diterima sekarang</th>
                                <th class="text-right py-3 px-4 w-32">Diterima benar</th>
                                <th class="text-right py-3 px-4 w-32">Dipesan benar</th>
                                <th class="text-right py-3 px-4">Sisa ditunggu</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800">
                            @foreach ($po->items as $item)
                                <tr x-data="{ l: lines.find(x => x.sku === @js($item->sku)) }">
                                    <td class="py-3 px-4 font-mono text-cyan-400 font-bold">{{ $item->sku }}</td>
                                    <td class="py-3 px-4 text-white">{{ $item->masterSku?->product_name ?? '-' }} {{ $item->masterSku?->size }}</td>
                                    <td class="py-3 px-4 text-right text-slate-300 whitespace-nowrap">{{ number_format($item->qty_ordered) }} / <span class="text-emerald-400">{{ number_format($item->qty_received) }}</span></td>
                                    <td class="py-3 px-4 text-right">
                                        <input type="number" name="received[{{ $item->sku }}]" min="0" max="{{ $item->qty_received }}" required x-model="newReceived['{{ $item->sku }}']" @input="reviewing = false"
                                            class="w-24 px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-white text-right focus:border-orange-400 focus:outline-none">
                                    </td>
                                    <td class="py-3 px-4 text-right">
                                        <input type="number" name="ordered[{{ $item->sku }}]" min="1" required x-model="newOrdered['{{ $item->sku }}']" @input="reviewing = false"
                                            class="w-24 px-3 py-2 bg-slate-800 border border-amber-500/40 rounded-lg text-white text-right focus:border-amber-400 focus:outline-none">
                                    </td>
                                    <td class="py-3 px-4 text-right whitespace-nowrap">
                                        <span class="font-semibold" :class="remaining(l) > 0 ? 'text-orange-400' : (remaining(l) === 0 ? 'text-slate-500' : 'text-red-400')"
                                            x-text="remaining(l) > 0 ? remaining(l) + ' pcs' : (remaining(l) === 0 ? 'Lengkap' : 'Dipesan kurang dari diterima')"></span>
                                        <span x-show="excess(l) > 0" class="block text-[11px] text-red-300" x-text="'stok dikurangi ' + excess(l) + ' pcs'"></span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-3">
                <div>
                    <label class="block text-sm font-medium text-slate-300 mb-2">Alasan <span class="text-red-400">*</span></label>
                    <input type="text" name="reason" required maxlength="500" x-model="reason" placeholder="mis. bagian penerimaan salah info, yang datang baru 60 pcs"
                        class="w-full px-4 py-3 bg-slate-800 border border-slate-700 rounded-xl text-white focus:border-orange-400 focus:outline-none">
                    <p class="text-xs text-slate-500 mt-2">Angka sebelum dan sesudah beserta alasannya dicatat di catatan PO dan Audit Trail.</p>
                </div>
                <label class="flex items-start gap-2 text-sm text-slate-300">
                    <input type="hidden" name="return_orders" value="0">
                    <input type="checkbox" name="return_orders" value="1" x-model="returnOrders" class="mt-1 rounded">
                    <span>Jika barang yang dikurangi sudah dijatah untuk order yang belum diambil, kembalikan order itu ke <b>Menunggu Stok</b>. Order akan otomatis masuk antrean lagi saat sisa barangnya diterima. Order yang sudah mulai picking tidak disentuh.</span>
                </label>
            </div>

            <div class="flex items-center gap-3" x-show="!reviewing">
                <a href="{{ route('po.show', $po->id) }}" class="px-6 py-3 bg-slate-800 hover:bg-slate-700 text-white font-semibold rounded-xl border border-slate-700">Batal</a>
                <button type="button" @click="review()" :disabled="changed().length === 0 || invalid().length > 0 || stillComplete()"
                    class="flex-1 py-3 bg-orange-600 hover:bg-orange-500 disabled:opacity-40 disabled:cursor-not-allowed text-on-accent font-bold rounded-xl"
                    x-text="invalid().length ? 'Ada qty yang belum benar' : (changed().length === 0 || stillComplete() ? 'Belum ada sisa yang ditunggu' : 'Periksa Ringkasan (sisa ' + totalRemaining() + ' pcs)')"></button>
            </div>

            <!-- Pengecekan terakhir sebelum PO dibuka kembali dan stok dikurangi -->
            <div x-show="reviewing" x-cloak x-ref="summary" class="bg-slate-900 border-2 border-orange-500/60 rounded-2xl p-6 space-y-4">
                <div>
                    <h3 class="text-lg font-semibold text-white">Pengecekan Terakhir</h3>
                    <p class="text-sm text-slate-400">Cocokkan dengan surat jalan dan barang fisik di rak sebelum disimpan.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-xs text-slate-400 border-b border-slate-800">
                                <th class="text-left py-2 pr-4">SKU</th>
                                <th class="text-right py-2 pr-4">Diterima</th>
                                <th class="text-right py-2 pr-4">Dipesan</th>
                                <th class="text-right py-2 pr-4">Sisa ditunggu</th>
                                <th class="text-left py-2">Stok dikurangi dari</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-800">
                            <template x-for="l in changed()" :key="l.sku">
                                <tr>
                                    <td class="py-2 pr-4"><span class="font-mono text-cyan-400 font-bold" x-text="l.sku"></span><span class="block text-xs text-slate-500" x-text="l.name"></span></td>
                                    <td class="py-2 pr-4 text-right text-white whitespace-nowrap"><span x-show="rec(l) !== l.received" class="text-slate-500 line-through mr-1" x-text="l.received"></span><span x-text="rec(l)"></span></td>
                                    <td class="py-2 pr-4 text-right text-white whitespace-nowrap"><span x-show="ord(l) !== l.ordered" class="text-slate-500 line-through mr-1" x-text="l.ordered"></span><span x-text="ord(l)"></span></td>
                                    <td class="py-2 pr-4 text-right text-orange-400 font-semibold" x-text="Math.max(0, remaining(l))"></td>
                                    <td class="py-2 font-mono text-xs text-slate-300" x-text="reversal(l)"></td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <p class="text-xs text-slate-400">Alasan: <span class="text-slate-200" x-text="reason || '-'"></span></p>
                <p class="text-xs text-slate-400">PO akan kembali <b class="text-orange-300">Diterima Sebagian</b> dengan sisa <span class="text-orange-300 font-semibold" x-text="totalRemaining()"></span> pcs ditunggu.</p>
                <label class="flex items-start gap-3 p-3 rounded-xl bg-slate-800/60 border border-slate-700 cursor-pointer">
                    <input type="checkbox" name="final_check" value="1" x-model="checked" class="mt-1 w-5 h-5 rounded">
                    <span class="text-sm text-white">Saya sudah mengecek: qty yang benar-benar datang dan sisa yang masih ditunggu sesuai ringkasan di atas.</span>
                </label>
                <div class="flex items-center gap-3">
                    <button type="button" @click="reviewing = false" class="px-6 py-3 bg-slate-800 hover:bg-slate-700 text-white font-semibold rounded-xl border border-slate-700">Ubah lagi</button>
                    <button type="submit" :disabled="!checked"
                        class="flex-1 py-3 bg-orange-600 hover:bg-orange-500 disabled:opacity-40 disabled:cursor-not-allowed text-on-accent font-bold rounded-xl">Buka Kembali PO</button>
                </div>
            </div>
        </form>
    </div>
</x-app-layout>
