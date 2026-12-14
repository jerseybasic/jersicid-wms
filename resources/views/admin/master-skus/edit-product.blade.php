@php
    $input = 'w-full px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-white text-sm focus:border-cyan-400 focus:outline-none transition';
    $label = 'block text-xs font-medium text-slate-400 mb-1';
@endphp
<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center gap-4">
            <a href="{{ route('master-skus.index') }}"
                class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-white text-sm font-semibold rounded-xl transition flex items-center gap-2 border border-slate-700">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                Kembali
            </a>
            <div class="min-w-0">
                <h2 class="font-semibold text-xl text-white leading-tight truncate">Edit produk: {{ $first->product_name }}</h2>
                <p class="text-sm text-slate-400 mt-1">{{ $skus->count() }} size diubah sekaligus dalam satu form</p>
            </div>
        </div>
    </x-slot>

    <div class="max-w-6xl mx-auto space-y-4" x-data="productEditor()">
        @if (session('success'))
            <div class="p-4 bg-emerald-900/30 border border-emerald-500/50 text-emerald-400 rounded-xl">{{ session('success') }}</div>
        @endif

        @if ($errors->any())
            <div class="p-4 bg-red-900/30 border border-red-500/50 rounded-xl">
                <ul class="text-sm text-red-400 space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>• {{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('master-skus.product.update') }}" class="space-y-4">
            @csrf
            @method('PUT')
            @foreach ($group as $key => $value)
                <input type="hidden" name="group[{{ $key }}]" value="{{ $value }}">
            @endforeach

            <!-- Data yang sama untuk semua size -->
            <section class="bg-slate-900 border border-slate-800 rounded-2xl p-5">
                <h3 class="text-base font-semibold text-white">Data produk</h3>
                <p class="text-xs text-slate-400 mt-1 mb-4">Berlaku untuk semua size di bawah.</p>
                <div class="grid grid-cols-1 md:grid-cols-6 gap-4">
                    <div class="md:col-span-4">
                        <label class="{{ $label }}">Nama produk <span class="text-red-400">*</span></label>
                        <input type="text" name="product_name" value="{{ old('product_name', $first->product_name) }}" required maxlength="255" class="{{ $input }}">
                    </div>
                    <div class="md:col-span-2">
                        <label class="{{ $label }}">Article</label>
                        <input type="text" name="article" value="{{ old('article', $sharedArticle) }}" maxlength="100"
                            placeholder="{{ $sharedArticle === null ? 'Berbeda per size' : '' }}" class="{{ $input }} placeholder-slate-500">
                        @if ($sharedArticle === null)
                            <p class="text-[11px] text-slate-500 mt-1">Saat ini: {{ $articleList }}. Biarkan kosong agar tidak diubah.</p>
                        @endif
                    </div>
                    <div class="md:col-span-2">
                        <label class="{{ $label }}">Versi <span class="text-red-400">*</span></label>
                        <input type="text" name="version" value="{{ old('version', $first->version) }}" required maxlength="50" class="{{ $input }}">
                    </div>
                    <div class="md:col-span-2">
                        <label class="{{ $label }}">Sub versi</label>
                        <input type="text" name="sub_version" value="{{ old('sub_version', $first->sub_version) }}" maxlength="50" class="{{ $input }}">
                    </div>
                    <div class="md:col-span-2">
                        <label class="{{ $label }}">Kategori size <span class="text-red-400">*</span></label>
                        <select name="size_category" required class="{{ $input }}">
                            @foreach (['DEWASA' => 'Dewasa', 'KIDS' => 'Kids', 'TEENS' => 'Teens'] as $value => $text)
                                <option value="{{ $value }}" @selected(old('size_category', $first->size_category) === $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </section>

            <!-- Isi cepat -->
            <section class="bg-slate-900 border border-slate-800 rounded-2xl p-5">
                <h3 class="text-base font-semibold text-white">Isi cepat semua size</h3>
                <p class="text-xs text-slate-400 mt-1 mb-4">Isi kolom yang mau disamakan, lalu tekan <span class="text-slate-200">Terapkan ke semua size</span>. Kolom yang kosong tidak mengubah apa pun. Belum tersimpan sampai Anda menekan Simpan.</p>
                <div class="grid grid-cols-2 md:grid-cols-5 gap-3 items-end">
                    <div>
                        <label class="{{ $label }}">Harga jual (Rp)</label>
                        <input type="number" min="0" x-model="quick.price" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}">HPP (Rp)</label>
                        <input type="number" min="0" x-model="quick.cost_price" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}">Berat (gram)</label>
                        <input type="number" min="0" x-model="quick.standard_weight_gram" class="{{ $input }}">
                    </div>
                    <div>
                        <label class="{{ $label }}">Stok minimum</label>
                        <input type="number" min="0" x-model="quick.min_stock" class="{{ $input }}">
                    </div>
                    <button type="button" @click="applyAll()"
                        class="col-span-2 md:col-span-1 px-4 py-2 bg-slate-800 hover:bg-slate-700 text-cyan-300 text-sm font-semibold rounded-lg border border-slate-700 transition">
                        Terapkan ke semua size
                    </button>
                </div>
                <p x-show="applied" x-transition class="text-xs text-emerald-400 mt-3" x-text="applied"></p>
            </section>

            <!-- Data per size -->
            <section class="bg-slate-900 border border-slate-800 rounded-2xl p-5">
                <h3 class="text-base font-semibold text-white mb-1">Data per size</h3>
                <p class="text-xs text-slate-400 mb-4">Kode SKU tidak bisa diubah di sini karena sudah dipakai stok, rak, dan order.</p>

                <div class="space-y-3">
                    @foreach ($skus as $sku)
                        @php $f = fn ($field) => old("sizes.{$sku->id}.{$field}", $sku->{$field}); @endphp
                        <div class="rounded-xl border p-4 {{ $sku->status === 'AKTIF' ? 'border-slate-800 bg-slate-950/40' : 'border-slate-800 bg-slate-950/20 opacity-80' }}" data-size-row>
                            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 mb-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    <span class="min-w-[2.5rem] h-10 px-2 bg-cyan-500/10 text-cyan-400 text-sm font-bold rounded-lg flex items-center justify-center font-mono">{{ $sku->size }}</span>
                                    <div class="min-w-0">
                                        <p class="text-sm font-mono font-semibold text-white break-all">{{ $sku->sku }}</p>
                                        <p class="text-[11px] text-slate-500">Stok {{ number_format((int) ($stock[$sku->sku] ?? 0)) }} pcs · Article {{ $sku->article }}</p>
                                    </div>
                                </div>
                                <a href="{{ route('master-skus.edit', $sku->id) }}" class="text-[11px] text-slate-400 hover:text-cyan-300 whitespace-nowrap">Detail &amp; lokasi stok</a>
                            </div>
                            <div class="grid grid-cols-2 md:grid-cols-7 gap-3">
                                <div>
                                    <label class="{{ $label }}">Size *</label>
                                    <input type="text" name="sizes[{{ $sku->id }}][size]" value="{{ $f('size') }}" required maxlength="20" class="{{ $input }} font-mono">
                                </div>
                                <div>
                                    <label class="{{ $label }}">Size token</label>
                                    <input type="text" name="sizes[{{ $sku->id }}][size_token]" value="{{ $f('size_token') }}" maxlength="50" class="{{ $input }}">
                                </div>
                                <div>
                                    <label class="{{ $label }}">Harga jual *</label>
                                    <input type="number" name="sizes[{{ $sku->id }}][price]" value="{{ $f('price') }}" required min="0" data-field="price" class="{{ $input }}">
                                </div>
                                <div>
                                    <label class="{{ $label }}">HPP</label>
                                    <input type="number" name="sizes[{{ $sku->id }}][cost_price]" value="{{ $f('cost_price') }}" min="0" data-field="cost_price" class="{{ $input }}">
                                </div>
                                <div>
                                    <label class="{{ $label }}">Berat (g) *</label>
                                    <input type="number" name="sizes[{{ $sku->id }}][standard_weight_gram]" value="{{ $f('standard_weight_gram') }}" required min="0" data-field="standard_weight_gram" class="{{ $input }}">
                                </div>
                                <div>
                                    <label class="{{ $label }}">Stok min *</label>
                                    <input type="number" name="sizes[{{ $sku->id }}][min_stock]" value="{{ $f('min_stock') }}" required min="0" data-field="min_stock" class="{{ $input }}">
                                </div>
                                <div class="col-span-2 md:col-span-1">
                                    <label class="{{ $label }}">Status *</label>
                                    <select name="sizes[{{ $sku->id }}][status]" required class="{{ $input }}">
                                        <option value="AKTIF" @selected($f('status') === 'AKTIF')>Aktif</option>
                                        <option value="NONAKTIF" @selected($f('status') === 'NONAKTIF')>Nonaktif</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>

            <div class="sticky bottom-0 z-10 -mx-1 px-1 py-3 bg-slate-950/90 backdrop-blur flex items-center gap-3">
                <a href="{{ route('master-skus.index') }}"
                    class="px-5 py-3 bg-slate-800 hover:bg-slate-700 text-white font-semibold rounded-xl border border-slate-700 transition">Batal</a>
                <button type="submit"
                    class="flex-1 py-3 bg-cyan-500 hover:bg-cyan-400 text-slate-900 font-bold rounded-xl transition">
                    Simpan {{ $skus->count() }} size
                </button>
            </div>
        </form>
    </div>

    <script>
        function productEditor() {
            return {
                quick: { price: '', cost_price: '', standard_weight_gram: '', min_stock: '' },
                applied: '',
                applyAll() {
                    const filled = Object.entries(this.quick).filter(([, value]) => value !== '' && value !== null);
                    if (!filled.length) {
                        this.applied = 'Isi dulu minimal satu kolom isi cepat.';
                        return;
                    }
                    filled.forEach(([field, value]) => {
                        document.querySelectorAll(`[data-size-row] [data-field="${field}"]`).forEach(el => { el.value = value; });
                    });
                    this.applied = `Diterapkan ke ${document.querySelectorAll('[data-size-row]').length} size. Tekan Simpan untuk menyimpan.`;
                },
            };
        }
    </script>
</x-app-layout>
