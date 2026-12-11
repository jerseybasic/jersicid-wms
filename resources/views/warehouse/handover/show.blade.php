<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-3 sm:gap-4 min-w-0">
            <a href="{{ route('gudang.handover') }}" title="Kembali" class="shrink-0 px-3 sm:px-4 py-2 bg-slate-800 hover:bg-slate-700 text-white text-sm font-semibold rounded-xl transition-all flex items-center gap-2 border border-slate-700">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                <span class="hidden sm:inline">Kembali</span>
            </a>
            <div class="min-w-0">
                <h2 class="font-semibold text-lg sm:text-xl text-white leading-tight truncate">Serah Terima {{ $handover->courier }}</h2>
                <p class="text-xs sm:text-sm text-slate-400 mt-0.5 font-mono truncate">{{ $handover->handover_number }}</p>
            </div>
        </div>
    </x-slot>

    <div class="max-w-3xl mx-auto space-y-4">
        @if (session('success'))
            <div class="p-3 bg-emerald-900/30 border border-emerald-500/50 text-emerald-400 rounded-lg text-sm">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="p-3 bg-red-900/30 border border-red-500/50 text-red-400 rounded-lg text-sm">{{ session('error') }}</div>
        @endif

        <div class="grid grid-cols-2 gap-3">
            <div class="bg-slate-900 border border-slate-800 rounded-xl p-3 text-center">
                <p class="text-3xl font-bold text-cyan-400" data-scan-qty="count">{{ $scannedIds->count() }}</p>
                <p class="text-xs text-slate-400">Paket di-scan</p>
            </div>
            <div class="bg-slate-900 border border-slate-800 rounded-xl p-3 text-center">
                <p class="text-3xl font-bold text-white">{{ $orders->count() }}</p>
                <p class="text-xs text-slate-400">Paket {{ $handover->courier }} siap kirim</p>
            </div>
        </div>

        <x-scan-box :endpoint="route('gudang.handover.scan', $handover)" :with-bin="false"
            hint="Scan resi di label setiap paket yang diserahkan ke kurir." />

        @php
            // Paket yang bisa ditandai tanpa scan: sudah punya resi (paket tanpa resi harus dilengkapi dulu)
            $markable = $orders->filter(fn ($order) => filled($order->tracking_number))->pluck('id')->values();
        @endphp
        <div x-data="handoverBulk(@js($markable), @js($scannedIds->keys()->values()), @js($handover->courier))"
             @scan-handled.window="scanned($event.detail)" class="space-y-4" :class="selected.length && 'pb-24'">
            <form id="bulk-mark" method="POST" action="{{ route('gudang.handover.mark', $handover) }}">@csrf</form>

            {{-- Label tidak bisa di-scan: tandai sekaligus tanpa copy-paste resi satu per satu --}}
            <div x-show="waiting().length" x-cloak class="bg-slate-900 border border-slate-800 rounded-xl p-4 flex flex-col sm:flex-row sm:items-center gap-3">
                <p class="flex-1 text-sm text-slate-300">
                    Resi tidak bisa di-scan? <span class="text-slate-400">Tandai sekaligus, paketnya dicatat sebagai <span class="text-amber-300">manual</span>.</span>
                </p>
                <button type="submit" form="bulk-mark" name="mode" value="all" x-show="!done.length"
                        @click="confirmMark($event, waiting().length, 'Tandai SEMUA')"
                        class="shrink-0 w-full sm:w-auto px-4 py-2.5 bg-amber-500 hover:bg-amber-400 text-slate-900 text-sm font-bold rounded-xl">
                    Tandai Semua Sudah Scan (<span x-text="waiting().length"></span>)
                </button>
                <button type="submit" form="bulk-mark" name="mode" value="rest" x-show="done.length" x-cloak
                        @click="confirmMark($event, waiting().length, 'Tandai SISA')"
                        class="shrink-0 w-full sm:w-auto px-4 py-2.5 bg-amber-500 hover:bg-amber-400 text-slate-900 text-sm font-bold rounded-xl">
                    Tandai Sisa yang Belum Discan (<span x-text="waiting().length"></span>)
                </button>
            </div>

            <section class="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-800 flex items-center gap-3">
                    @if ($markable->isNotEmpty())
                        <input type="checkbox" aria-label="Pilih semua paket yang belum di-scan" title="Pilih semua yang belum di-scan"
                               :checked="waiting().length && selected.length === waiting().length" :disabled="!waiting().length"
                               @change="selected = $event.target.checked ? waiting() : []"
                               class="w-5 h-5 rounded border-slate-600 bg-slate-800 text-cyan-500 focus:ring-cyan-500 disabled:opacity-30">
                    @endif
                    <h3 class="flex-1 text-base font-semibold text-white">Paket {{ $handover->courier }}</h3>
                </div>
                @if ($orders->isEmpty())
                    <p class="p-6 text-center text-sm text-slate-500">Tidak ada paket Siap Kirim untuk kurir ini.</p>
                @else
                    <div class="divide-y divide-slate-800">
                        @foreach ($orders as $order)
                            @php
                                $scanned = isset($scannedIds[$order->id]);
                                $hasResi = filled($order->tracking_number);
                            @endphp
                            <div class="p-4 flex items-center gap-3" :class="selected.includes(@js($order->id)) && 'bg-cyan-500/5'">
                                {{-- Paket yang sudah di-scan terkunci; paket tanpa resi harus diisi resinya dulu --}}
                                <input type="checkbox" form="bulk-mark" name="orders[]" value="{{ $order->id }}" x-model="selected"
                                       aria-label="Pilih {{ $order->order_number }}"
                                       @if ($hasResi) :disabled="done.includes(@js($order->id))" @else disabled title="Belum ada resi" @endif
                                       class="shrink-0 w-5 h-5 rounded border-slate-600 bg-slate-800 text-cyan-500 focus:ring-cyan-500 disabled:opacity-30 disabled:cursor-not-allowed">
                                <div class="flex-1 min-w-0 {{ $hasResi ? 'cursor-pointer' : '' }}" @if ($hasResi) @click="toggle(@js($order->id))" @endif>
                                    <p class="font-mono text-sm font-bold text-white break-all">{{ $order->tracking_number ?: 'Belum ada resi' }}</p>
                                    <p class="text-xs text-slate-400 truncate">{{ $order->order_number }} · {{ $order->customer_name }} · {{ (int) $order->items_sum_qty_ordered }} pcs</p>
                                </div>
                                <div class="shrink-0 text-right">
                                    <p class="text-xs font-semibold {{ $scanned ? 'text-emerald-400' : 'text-amber-400' }}" data-scan-qty="row-{{ $order->id }}">{{ $scanned ? 'Sudah di-scan' : 'Belum di-scan' }}</p>
                                    @if (isset($manualIds[$order->id]))
                                        <p class="text-[11px] text-amber-300">ditandai manual</p>
                                    @endif
                                    @if ($scanned)
                                        <form method="POST" action="{{ route('gudang.handover.remove', [$handover, $order]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-xs text-slate-400 hover:text-red-400 underline">keluarkan</button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            {{-- Bar aksi untuk paket yang dicentang --}}
            <div x-show="selected.length" x-cloak x-transition
                 class="fixed bottom-4 inset-x-4 md:inset-x-auto md:right-6 z-40 bg-slate-800 border border-slate-600 rounded-2xl shadow-2xl p-3 flex items-center gap-2">
                <span class="flex-1 md:flex-none text-sm font-semibold text-white px-1" x-text="selected.length + ' paket dipilih'"></span>
                <button type="button" @click="selected = []" class="px-3 py-2 text-sm text-slate-300 hover:text-white">Batal</button>
                <button type="submit" form="bulk-mark" name="mode" value="selected"
                        @click="confirmMark($event, selected.length, 'Tandai')"
                        class="px-4 py-2.5 bg-amber-500 hover:bg-amber-400 text-slate-900 text-sm font-bold rounded-xl">
                    Tandai Terpilih (<span x-text="selected.length"></span>)
                </button>
            </div>
        </div>

        @php
            // Paket ekspedisi ini yang masih tertinggal (dihitung ulang dari layar, karena scan tidak memuat ulang halaman)
            $total = $orders->filter(fn ($order) => filled($order->tracking_number))->count();
        @endphp
        <form method="POST" action="{{ route('gudang.handover.finish', $handover) }}" enctype="multipart/form-data" class="bg-slate-900 border border-slate-800 rounded-xl p-4 space-y-3"
              x-data="{ method: @js(old('method', $handover->method ?? \App\Models\CourierHandover::PICKUP)) }"
              onsubmit="const left = {{ $total }} - parseInt(document.querySelector('[data-scan-qty=count]').textContent || '0', 10);
                        return confirm((left > 0 ? 'Masih ada ' + left + ' paket ' + @js($handover->courier) + ' yang belum di-scan. Paket itu tetap Siap Kirim untuk penjemputan berikutnya.\n\n' : '') + 'Semua paket yang sudah di-scan akan berstatus Dikirim. Lanjutkan?')">
            @csrf
            {{-- Normalnya paket dijemput kurir. Kalau kurir tidak datang, paket kita antar (drop) sendiri ke agen/counter ekspedisi. --}}
            <fieldset>
                <legend class="block text-xs font-medium text-slate-400 mb-1">Cara serah terima</legend>
                <div class="grid grid-cols-2 gap-2">
                    @foreach (\App\Models\CourierHandover::METHODS as $value => $label)
                        <label class="flex items-center gap-2 px-3 py-2 rounded-lg border cursor-pointer text-sm"
                               :class="method === @js($value) ? 'border-cyan-500 bg-cyan-500/10 text-white' : 'border-slate-700 text-slate-300'">
                            <input type="radio" name="method" value="{{ $value }}" x-model="method" class="text-cyan-500 focus:ring-cyan-500">
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                <p class="text-[11px] text-slate-500 mt-1" x-show="method === 'PICKUP'">Kurir {{ $handover->courier }} menjemput paket di gudang.</p>
                <p class="text-[11px] text-slate-500 mt-1" x-show="method === 'DROP'" x-cloak>Kurir tidak menjemput, paket kita antar sendiri ke agen/counter {{ $handover->courier }}.</p>
            </fieldset>
            <div x-show="method === 'DROP'" x-cloak>
                <label for="drop_point" class="block text-xs font-medium text-slate-400 mb-1">Tempat drop</label>
                <input id="drop_point" type="text" name="drop_point" maxlength="100" value="{{ old('drop_point', $handover->drop_point) }}" placeholder="Contoh: Agen {{ $handover->courier }} Cimahi"
                       :required="method === 'DROP'"
                       class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white placeholder-slate-500 focus:border-cyan-500 focus:ring-cyan-500">
                @error('drop_point') <p class="text-xs text-red-400 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="driver_name" class="block text-xs font-medium text-slate-400 mb-1"
                       x-text="method === 'DROP' ? 'Nama petugas agen yang menerima (opsional)' : 'Nama kurir yang menerima (opsional)'">Nama kurir yang menerima (opsional)</label>
                <input id="driver_name" type="text" name="driver_name" maxlength="100" value="{{ old('driver_name') }}" placeholder="Contoh: Pak Andi {{ $handover->courier }}"
                       class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-white placeholder-slate-500 focus:border-cyan-500 focus:ring-cyan-500">
            </div>
            {{-- Bukti terima: tanda tangan kurir di layar dan/atau foto tumpukan paket --}}
            <div x-data="signaturePad()" class="space-y-1">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-slate-400" x-text="method === 'DROP' ? 'Tanda tangan petugas agen (opsional)' : 'Tanda tangan kurir (opsional)'">Tanda tangan kurir (opsional)</span>
                    <button type="button" x-show="signed" x-cloak @click="clear()" class="text-xs text-slate-400 hover:text-red-400">Hapus</button>
                </div>
                <canvas x-ref="canvas" class="w-full h-36 bg-white rounded-lg touch-none"
                    @pointerdown="start($event)" @pointermove="move($event)" @pointerup="end()" @pointerleave="end()"></canvas>
                <input type="hidden" name="signature" x-ref="input">
                <p class="text-[11px] text-slate-500" x-show="!signed" x-text="method === 'DROP' ? 'Minta petugas agen tanda tangan di kotak putih.' : 'Minta kurir tanda tangan di kotak putih.'">Minta kurir tanda tangan di kotak putih.</p>
            </div>
            <div>
                <label for="photo" class="block text-xs font-medium text-slate-400 mb-1"
                       x-text="method === 'DROP' ? 'Foto bukti drop / struk agen (opsional)' : 'Foto tumpukan paket (opsional)'">Foto tumpukan paket (opsional)</label>
                <input id="photo" type="file" name="photo" accept="image/*" capture="environment"
                       class="w-full text-sm text-slate-300 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-slate-700 file:text-white">
            </div>
            @error('signature') <p class="text-xs text-red-400">{{ $message }}</p> @enderror
            @error('photo') <p class="text-xs text-red-400">{{ $message }}</p> @enderror
            <button type="submit" class="w-full py-3 bg-emerald-500 hover:bg-emerald-400 text-slate-900 font-bold rounded-xl"><span x-text="method === 'DROP' ? 'Tandai sudah di-drop dan cetak manifest' : 'Serahkan dan cetak manifest'">Serahkan dan cetak manifest</span></button>
            <p class="text-xs text-slate-500">Paket yang belum di-scan tetap Siap Kirim dan bisa diserahkan di serah terima berikutnya.</p>
        </form>

        <form method="POST" action="{{ route('gudang.handover.destroy', $handover) }}" class="text-center"
              onsubmit="return confirm('Batalkan serah terima ini? Status paket tidak berubah.')">
            @csrf
            @method('DELETE')
            <button type="submit" class="text-sm text-red-400 hover:text-red-300 underline">Batalkan serah terima</button>
        </form>
    </div>

    <script>
        /** Tandai paket sudah di-scan secara massal (semua, terpilih, atau sisa) */
        function handoverBulk(markable, scannedIds, courier) {
            return {
                markable: markable,
                done: scannedIds,
                selected: [],
                /** Paket beresi yang belum di-scan */
                waiting() {
                    return this.markable.filter((id) => !this.done.includes(id));
                },
                toggle(id) {
                    if (this.done.includes(id)) return;
                    this.selected = this.selected.includes(id) ? this.selected.filter((x) => x !== id) : [...this.selected, id];
                },
                /** Paket yang baru di-scan langsung terkunci */
                scanned(result) {
                    if (!result.ok || !result.order_id) return;
                    this.done = [...this.done, result.order_id];
                    this.selected = this.selected.filter((id) => id !== result.order_id);
                },
                confirmMark(event, count, verb) {
                    if (!confirm(verb + ' ' + count + ' paket ' + courier + ' sebagai sudah di-scan tanpa scan resi?\n\nPaketnya dicatat sebagai manual di Audit Trail.')) {
                        event.preventDefault();
                    }
                },
            };
        }

        /** Kotak tanda tangan: goresan jari/pena disimpan sebagai PNG di input tersembunyi */
        function signaturePad() {
            return {
                signed: false,
                drawing: false,
                ctx: null,
                // Ukuran kanvas mengikuti lebar layar saat mulai menggores (bisa 0 saat halaman baru dimuat)
                setup() {
                    const canvas = this.$refs.canvas;
                    const ratio = window.devicePixelRatio || 1;
                    if (this.ctx && canvas.width === Math.round(canvas.offsetWidth * ratio)) {
                        return;
                    }
                    canvas.width = canvas.offsetWidth * ratio;
                    canvas.height = canvas.offsetHeight * ratio;
                    this.ctx = canvas.getContext('2d');
                    this.ctx.scale(ratio, ratio);
                    this.ctx.lineWidth = 2.5;
                    this.ctx.lineCap = 'round';
                    this.ctx.lineJoin = 'round';
                    this.ctx.strokeStyle = '#0f172a';
                },
                point(event) {
                    const rect = this.$refs.canvas.getBoundingClientRect();
                    return [event.clientX - rect.left, event.clientY - rect.top];
                },
                start(event) {
                    this.setup();
                    this.drawing = true;
                    this.$refs.canvas.setPointerCapture(event.pointerId);
                    this.ctx.beginPath();
                    this.ctx.moveTo(...this.point(event));
                },
                move(event) {
                    if (!this.drawing) {
                        return;
                    }
                    this.ctx.lineTo(...this.point(event));
                    this.ctx.stroke();
                    this.signed = true;
                },
                end() {
                    if (!this.drawing) {
                        return;
                    }
                    this.drawing = false;
                    if (this.signed) {
                        this.$refs.input.value = this.$refs.canvas.toDataURL('image/png');
                    }
                },
                clear() {
                    const canvas = this.$refs.canvas;
                    this.ctx?.clearRect(0, 0, canvas.width, canvas.height);
                    this.$refs.input.value = '';
                    this.signed = false;
                },
            };
        }
    </script>
</x-app-layout>
