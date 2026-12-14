@props([
    // URL POST untuk mode server (picking/packing). Kosong = mode lokal: halaman menangani event "scan-code".
    'endpoint' => null,
    // Kunci sessionStorage untuk mengingat lokasi bin yang terakhir di-scan
    'storageKey' => 'scan-bin',
    // Tampilkan kotak lokasi bin (picking, inbound, opname)
    'withBin' => true,
    'hint' => 'Scan lokasi rak dulu, lalu scan barang. Setiap scan barang menambah 1.',
    // Setelah semua item selesai: kotak scan pindah ke URL ini tanpa memuat ulang halaman (meja packing)
    'nextEndpoint' => null,
    'nextHint' => null,
])

<div x-data="scanBox(@js($endpoint), @js($storageKey), @js(route('gudang.command')), @js($nextEndpoint), @js($nextHint))"
    @scan-result.window="handle($event.detail)"
    class="rounded-2xl border-2 p-4 transition-colors"
    :class="{
        'border-slate-700 bg-slate-900': status === 'idle',
        'border-emerald-500 bg-emerald-900/30': status === 'ok',
        'border-amber-400 bg-amber-900/30': status === 'warn',
        'border-red-500 bg-red-900/40': status === 'error'
    }">
    <div class="flex flex-col md:flex-row md:items-end gap-3">
        <div class="flex-1">
            <div class="flex items-center justify-between mb-1">
                <label class="block text-xs font-semibold text-slate-300">Scan barcode</label>
                {{-- Scanner Bluetooth di HP: keyboard layar tidak perlu muncul setiap kali kotak scan aktif --}}
                <button type="button" @click="toggleKeyboard()" class="text-xs text-slate-400 hover:text-cyan-300"
                    x-text="scannerMode ? 'Mode scanner (keyboard disembunyikan)' : 'Mode ketik'"></button>
            </div>
            <div class="flex gap-2">
                <input type="text" x-ref="input" @keydown.enter.prevent="submit()" autocomplete="off" autofocus
                    :inputmode="scannerMode ? 'none' : 'text'"
                    placeholder="Arahkan scanner ke barcode..."
                    class="min-w-0 flex-1 px-4 py-3 bg-slate-800 border border-slate-600 rounded-xl text-white text-lg font-mono uppercase placeholder-slate-500 placeholder:font-sans placeholder:normal-case placeholder:text-base sm:placeholder:font-mono sm:placeholder:uppercase sm:placeholder:text-lg focus:border-cyan-400 focus:outline-none">
                {{-- Tanpa scanner: pakai kamera HP --}}
                <button type="button" @click="openCamera()" title="Scan pakai kamera HP"
                    class="shrink-0 flex items-center gap-2 px-4 bg-cyan-500 hover:bg-cyan-400 text-slate-900 font-bold rounded-xl">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span class="hidden sm:inline">Kamera</span>
                </button>
            </div>
        </div>
        @if ($withBin)
            <div class="md:w-56">
                <p class="text-xs font-semibold text-slate-300 mb-1">Lokasi aktif</p>
                <div class="flex items-center gap-2 px-4 py-3 bg-slate-800 border border-slate-600 rounded-xl">
                    <span class="flex-1 font-mono text-lg" :class="bin ? 'text-cyan-400' : 'text-slate-500'"
                        x-text="bin || 'belum dipilih'"></span>
                    <button type="button" x-show="bin" @click="setBin(''); focus()"
                        class="text-xs text-slate-400 hover:text-red-400">hapus</button>
                </div>
            </div>
        @endif
    </div>
    {{-- Picking gabungan: nomor keranjang tujuan barang yang baru di-scan --}}
    <div x-show="basket" x-cloak class="mt-3 flex items-center gap-3 px-4 py-3 rounded-xl bg-cyan-500 text-slate-900">
        <span class="text-sm font-bold uppercase">Masukkan ke keranjang</span>
        <span class="ml-auto text-4xl font-black leading-none" x-text="basket"></span>
    </div>
    <p class="mt-3 text-sm font-semibold"
        :class="{ 'text-slate-400': status === 'idle', 'text-emerald-400': status === 'ok', 'text-amber-300': status === 'warn', 'text-red-400': status === 'error' }"
        x-text="message || @js($hint)"></p>
    <p x-show="pending > 0" x-cloak class="mt-2 inline-flex items-center gap-2 px-3 py-1 rounded-lg bg-amber-500/15 text-amber-300 text-xs font-bold">
        <span x-text="pending"></span> scan tersimpan di HP, menunggu koneksi
    </p>
</div>

@once
    <script>
        /** Ketuk barang di daftar (+1/-1): hasilnya ditampilkan di kotak scan seperti hasil scan */
        async function scanTap(url, body) {
            let result;
            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify(body),
                });
                const data = await response.json();
                result = data.message && data.ok !== undefined ? data : { ok: false, message: data.message || 'Gagal.' };
            } catch (e) {
                result = { ok: false, message: 'Koneksi gagal. Coba lagi.' };
            }
            // tap: hasil ketukan di daftar, jadi layar tidak boleh dipindah ke kotak scan di atas
            window.dispatchEvent(new CustomEvent('scan-result', { detail: { ...result, tap: true } }));
        }

        function scanBox(endpoint, storageKey, commandUrl, nextEndpoint, nextHint) {
            return {
                endpoint: endpoint,
                nextEndpoint: nextEndpoint,
                nextHint: nextHint,
                commandUrl: commandUrl,
                storageKey: storageKey,
                bin: '',
                status: 'idle',
                message: '',
                basket: null,
                busy: false,
                audio: null,
                scannerMode: false,
                camera: null,
                // Scan yang tersimpan di HP karena offline (resources/js/scan-queue.js)
                pending: 0,
                quiet: false,

                init() {
                    try {
                        this.bin = sessionStorage.getItem(this.storageKey) || '';
                        this.scannerMode = localStorage.getItem('scan-scanner-mode') === '1';
                    } catch (e) {}
                    const recount = () => { this.pending = window.scanQueue?.countFor(this.storageKey) || 0; };
                    this.$nextTick(recount);
                    window.addEventListener('scan-queue-changed', recount);
                    // Antrean terkirim: hasilnya diterapkan ke halaman ini (angka, rak aktif) tanpa bunyi
                    window.addEventListener('scan-queue-flushed', (e) => {
                        const mine = e.detail.results.filter((r) => r.item.key === this.storageKey && r.item.url === this.endpoint);
                        this.quiet = true;
                        mine.forEach((r) => this.handle(r.result));
                        this.quiet = false;
                        if (this.storageKey in e.detail.bins && e.detail.bins[this.storageKey]) this.setBin(e.detail.bins[this.storageKey]);
                        recount();
                    });
                },

                /** Simpan scan di HP saat offline; dikirim otomatis saat koneksi kembali */
                queueOffline(url, code, scanId) {
                    window.scanQueue.add({ id: scanId, url: url, code: code, bin: this.bin, key: this.storageKey });
                    this.status = 'warn';
                    this.message = 'Offline: ' + code + ' disimpan di HP dan dikirim otomatis saat koneksi kembali.';
                    this.beep(true);
                    this.camera?.setResult(true, this.message);
                },

                toggleKeyboard() {
                    this.scannerMode = !this.scannerMode;
                    try {
                        localStorage.setItem('scan-scanner-mode', this.scannerMode ? '1' : '0');
                    } catch (e) {}
                    this.$refs.input.blur();
                    this.focus();
                },

                focus(fromTap = false) {
                    // Saat kamera terbuka, keyboard layar jangan ikut muncul
                    if (this.camera) return;
                    // Ketuk +1/-1 di HP (tanpa mode scanner): jangan munculkan keyboard, karena layar ikut bergeser
                    if (fromTap && !this.scannerMode && window.matchMedia('(pointer: coarse)').matches) return;
                    // preventScroll: kotak scan tetap siap menerima scan tanpa menggulir halaman ke atas
                    this.$nextTick(() => this.$refs.input.focus({ preventScroll: true }));
                },

                /** Kamera HP: setiap kode yang terbaca diproses seperti hasil scanner */
                async openCamera() {
                    this.$refs.input.blur();
                    const camera = await window.openCameraScan((code, camera) => {
                        this.camera = camera;
                        this.$refs.input.value = code;
                        this.submit();
                    }, {
                        title: 'Scan pakai kamera',
                        onClose: () => {
                            this.camera = null;
                            this.focus();
                        },
                    });
                    this.camera = camera.isOpen() ? camera : null;
                },

                setBin(code) {
                    this.bin = code;
                    try {
                        sessionStorage.setItem(this.storageKey, code);
                    } catch (e) {}
                },

                async submit() {
                    const code = this.$refs.input.value.trim().toUpperCase();
                    this.$refs.input.value = '';
                    if (!code || this.busy) {
                        return;
                    }

                    // QR perintah (CMD-...) bekerja di kotak scan mana pun
                    const url = code.startsWith('CMD-') ? this.commandUrl : this.endpoint;

                    if (!url) {
                        // Mode lokal: halaman memproses kode lalu memanggil respond()
                        window.dispatchEvent(new CustomEvent('scan-code', {
                            detail: { code: code, bin: this.bin, respond: (result) => this.handle(result) }
                        }));
                        return;
                    }

                    // Scan barang (bukan QR perintah) boleh disimpan di HP saat offline
                    const queueable = !!window.scanQueue && url !== this.commandUrl;
                    const scanId = window.scanQueue?.newScanId() || '';
                    if (queueable && (!navigator.onLine || this.pending > 0)) {
                        // Offline, atau masih ada antrean: simpan supaya urutan scan tetap terjaga
                        this.queueOffline(url, code, scanId);
                        if (navigator.onLine) window.scanQueue.flush();
                        this.focus();
                        return;
                    }

                    this.busy = true;
                    try {
                        const response = await fetch(url, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                                'X-Scan-Id': scanId,
                            },
                            body: JSON.stringify({ code: code, bin_code: this.bin }),
                        });
                        const data = await response.json();
                        this.handle(data.message && data.ok !== undefined ? data : { ok: false, message: data.message || 'Scan gagal.' });
                    } catch (e) {
                        if (queueable && e instanceof TypeError) {
                            // Jaringan putus di tengah jalan: kirim ulang nanti dengan id yang sama
                            this.queueOffline(url, code, scanId);
                        } else {
                            this.handle({ ok: false, message: 'Koneksi gagal. Coba scan lagi.' });
                        }
                    } finally {
                        this.busy = false;
                        this.focus();
                    }
                },

                handle(result) {
                    if (result.type === 'bin' && result.bin_code) {
                        this.setBin(result.bin_code);
                    }
                    // Rak yang benar-benar dipakai (bisa berbeda dari lokasi aktif yang tertinggal)
                    if (result.ok && result.active_bin && this.bin) {
                        this.setBin(result.active_bin);
                    }

                    (result.items || []).forEach((item) => {
                        document.querySelectorAll('[data-scan-qty="' + item.id + '"]').forEach((el) => {
                            const isInput = 'value' in el && el.tagName === 'INPUT';
                            const changed = String(isInput ? el.value : el.textContent.trim()) !== String(item.qty);
                            if (isInput) {
                                el.value = item.qty;
                            } else {
                                el.textContent = item.qty;
                            }
                            if (item.class) {
                                el.className = item.class;
                            }
                            // Mikro-animasi: angka "melompat" dan baris barang berkilat hijau sesaat,
                            // supaya mata langsung tahu barang mana yang barusan masuk (CSS di app.css).
                            if (changed && result.ok) {
                                this.pulse(el, 'scan-bump');
                                const row = el.closest('[data-scan-row], tr');
                                if (row) this.pulse(row, 'scan-flash');
                            }
                        });
                    });

                    // Halaman bisa ikut bereaksi atas hasil scan (misalnya mengunci centang paket yang sudah di-scan)
                    window.dispatchEvent(new CustomEvent('scan-handled', { detail: result }));

                    this.basket = result.ok && result.basket && result.type !== 'undo' ? result.basket : null;
                    this.status = result.ok ? (result.warning ? 'warn' : 'ok') : 'error';
                    this.message = result.message;
                    if (!this.quiet) this.beep(result.ok);
                    this.camera?.setResult(result.ok, result.message);
                    this.focus(result.tap);

                    if (result.ok && result.redirect) {
                        setTimeout(() => window.location.href = result.redirect, 400);
                        return;
                    }

                    if (result.completed && this.nextEndpoint) {
                        // Lanjut di layar yang sama: scan berikutnya memakai URL baru
                        this.endpoint = this.nextEndpoint;
                        this.nextEndpoint = null;
                        this.message = result.message + ' Semua item selesai. ' + (this.nextHint || '');
                        this.camera?.setResult(true, this.message);
                        window.dispatchEvent(new CustomEvent('scan-completed'));
                        return;
                    }

                    if (result.completed) {
                        this.message = result.message + ' Semua item selesai.';
                        setTimeout(() => window.location.reload(), 1200);
                    }
                },

                pulse(el, cls) {
                    el.classList.remove(cls);
                    void el.offsetWidth; // mulai ulang animasi bila barang yang sama di-scan lagi
                    el.classList.add(cls);
                    el.addEventListener('animationend', () => el.classList.remove(cls), { once: true });
                },

                beep(ok) {
                    try {
                        this.audio = this.audio || new (window.AudioContext || window.webkitAudioContext)();
                        const tones = ok ? [[880, 0, 0.12]] : [[220, 0, 0.25], [220, 0.35, 0.25]];
                        tones.forEach(([freq, start, length]) => {
                            const osc = this.audio.createOscillator();
                            const gain = this.audio.createGain();
                            osc.type = ok ? 'sine' : 'square';
                            osc.frequency.value = freq;
                            gain.gain.value = 0.2;
                            osc.connect(gain);
                            gain.connect(this.audio.destination);
                            osc.start(this.audio.currentTime + start);
                            osc.stop(this.audio.currentTime + start + length);
                        });
                    } catch (e) {}
                    if (!ok && navigator.vibrate) {
                        navigator.vibrate([200, 100, 200]);
                    }
                },
            };
        }
    </script>
@endonce
