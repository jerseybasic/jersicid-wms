{{-- Kotak cari cepat di header: saran muncul langsung saat mengetik (cocok sebagian, per kata), kata yang cocok ditandai.
     Enter membuka hasil (atau langsung ke data yang kodenya persis). Tekan "/" untuk fokus. --}}
<div x-data="quickSearch(@js(route('search')))" @keydown.window="shortcut($event)" @click.away="open = false" class="relative">
    {{-- Tombol untuk layar kecil --}}
    <button type="button" @click="mobile = true; $nextTick(() => $refs.input.focus())" x-show="!mobile"
        class="md:hidden p-2.5 text-slate-400 hover:text-white hover:bg-slate-800/80 rounded-xl border border-slate-800" title="Cari">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
    </button>

    <form method="GET" action="{{ route('search') }}" @submit="submit($event)" data-live-off
        :class="mobile ? 'fixed inset-x-0 top-0 z-50 p-3 bg-slate-900 border-b border-slate-800 flex' : 'hidden md:flex'"
        class="items-center gap-2">
        <div class="relative flex-1">
            <svg class="w-4 h-4 text-slate-500 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            <input x-ref="input" type="search" name="q" x-model="query" @input="typed()" @focus="open = groups.length > 0 || searched"
                @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)" @keydown.escape="close()"
                autocomplete="off" placeholder="Cari order, resi, SKU, rak..."
                class="w-full md:w-56 xl:w-72 pl-9 pr-10 py-2.5 bg-slate-800 border border-slate-700 rounded-xl text-sm text-white placeholder-slate-500 focus:border-cyan-400 focus:outline-none">
            <svg x-show="loading" x-cloak class="w-4 h-4 text-cyan-400 animate-spin absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"/></svg>
            <kbd x-show="!loading && !query" class="hidden md:block absolute right-3 top-1/2 -translate-y-1/2 text-[10px] text-slate-500 border border-slate-600 rounded px-1.5">/</kbd>
        </div>
        <button type="button" x-show="mobile" @click="close()" class="px-3 py-2 text-sm text-slate-300">Tutup</button>

        <div x-show="open" x-cloak
            class="absolute left-0 right-0 md:left-auto md:right-0 md:w-[28rem] md:max-w-[calc(100vw-2rem)] top-full mt-2 mx-3 md:mx-0 bg-slate-900 border border-slate-700 rounded-2xl shadow-2xl overflow-hidden max-h-[70vh] overflow-y-auto">
            <template x-for="group in groups" :key="group.label">
                <div>
                    <p class="px-4 py-2 text-[11px] font-semibold uppercase tracking-wider text-slate-500 bg-slate-800/60" x-text="group.label"></p>
                    <template x-for="item in group.items" :key="item.url">
                        <a :href="item.url" class="block px-4 py-2.5 border-b border-slate-800 hover:bg-slate-800/60"
                            :class="flat[active] === item ? 'bg-slate-800/80' : ''">
                            <p class="font-mono text-sm font-semibold text-cyan-400" x-html="mark(item.title)"></p>
                            <p class="text-xs text-slate-400 truncate" x-html="mark(item.subtitle)"></p>
                        </a>
                    </template>
                </div>
            </template>
            <p x-show="!groups.length && searched && !loading" class="px-4 py-6 text-sm text-center text-slate-400">Tidak ada yang cocok dengan "<span class="text-white" x-text="query.trim()"></span>".</p>
            <p x-show="!groups.length && loading" class="px-4 py-6 text-sm text-center text-slate-400">Mencari...</p>
            <p x-show="query.trim().length >= 2" class="px-4 py-2 text-[11px] text-slate-500 bg-slate-800/40">Enter: buka semua hasil</p>
        </div>
    </form>
</div>

@once
    <script>
        function quickSearch(url) {
            return {
                query: '', groups: [], flat: [], active: -1, open: false, searched: false, loading: false, mobile: false,
                timer: null, controller: null, cache: {}, words: [],

                shortcut(e) {
                    const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(e.target.tagName) || e.target.isContentEditable;
                    if (e.key === '/' && !typing) {
                        e.preventDefault();
                        this.mobile = window.innerWidth < 768;
                        this.$nextTick(() => this.$refs.input.focus());
                    }
                },

                // Dipanggil di setiap ketikan: hasil lama tetap tampil (tidak berkedip) sampai hasil baru datang
                typed() {
                    clearTimeout(this.timer);
                    const q = this.query.trim().replace(/\s+/g, ' ');
                    if (q.length < 2) { this.abort(); this.groups = []; this.flat = []; this.open = false; this.searched = false; this.loading = false; return; }
                    const key = q.toLowerCase();
                    if (this.cache[key]) { this.abort(); this.show(q, this.cache[key]); return; }
                    this.loading = true;
                    this.timer = setTimeout(() => this.fetchResults(q, key), 150);
                },

                abort() {
                    if (this.controller) { this.controller.abort(); this.controller = null; }
                },

                async fetchResults(q, key) {
                    this.abort();
                    const controller = this.controller = new AbortController();
                    try {
                        const res = await fetch(url + '?q=' + encodeURIComponent(q), {
                            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            signal: controller.signal,
                        });
                        if (!res.ok) throw new Error(res.status);
                        const data = await res.json();
                        if (controller !== this.controller) return;
                        this.cache[key] = data.groups || [];
                        this.show(q, this.cache[key]);
                    } catch (e) {
                        // Request lama dibatalkan, atau koneksi putus: Enter tetap membuka halaman hasil
                        if (controller === this.controller) this.loading = false;
                    } finally {
                        if (controller === this.controller) this.controller = null;
                    }
                },

                show(q, groups) {
                    this.words = q.toLowerCase().split(' ').filter(Boolean);
                    this.groups = groups;
                    this.flat = groups.flatMap(g => g.items);
                    this.active = -1;
                    this.searched = true;
                    this.loading = false;
                    this.open = true;
                },

                // Tebalkan bagian teks yang cocok dengan kata kunci (teks di-escape dulu supaya aman)
                mark(text) {
                    const esc = s => s.replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
                    text = String(text ?? '');
                    if (!this.words.length) return esc(text);
                    const pattern = new RegExp('(' + this.words.map(w => w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|') + ')', 'gi');
                    return text.split(pattern).map((part, i) => i % 2 ? '<mark class="bg-cyan-400/20 text-inherit rounded px-0.5">' + esc(part) + '</mark>' : esc(part)).join('');
                },

                move(step) {
                    if (!this.flat.length) return;
                    this.open = true;
                    this.active = (this.active + step + this.flat.length) % this.flat.length;
                },

                submit(e) {
                    if (this.active >= 0 && this.flat[this.active]) {
                        e.preventDefault();
                        window.location = this.flat[this.active].url;
                    }
                },

                close() {
                    this.open = false;
                    this.mobile = false;
                    this.$refs.input.blur();
                },
            };
        }
    </script>
@endonce
