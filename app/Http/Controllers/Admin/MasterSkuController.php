<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditTrail;
use App\Models\MasterSku;
use App\Models\SkuAlias;
use App\Models\UnregisteredSku;
use App\Models\StockActive;
use App\Services\MasterSkuRemoval;
use App\Services\MasterSkuSync;
use App\Services\WaitingStock;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;

class MasterSkuExport implements FromCollection, WithHeadings, WithMapping, WithStrictNullComparison
{
    public function collection(): Collection
    {
        return MasterSku::select('master_skus.*')
            ->selectRaw('COALESCE((SELECT SUM(qty) FROM stock_actives WHERE stock_actives.sku = master_skus.sku), 0) as current_stock')
            ->orderBy('master_skus.sku')
            ->get();
    }

    public function headings(): array
    {
        return [
            'SKU',
            'ARTICLE',
            'PRODUCT_NAME',
            'VERSION',
            'SUB_VERSION',
            'SIZE_CATEGORY',
            'SIZE',
            'SIZE_TOKEN',
            'PRICE',
            'COST_PRICE',
            'STANDARD_WEIGHT_GRAM',
            'MIN_STOCK',
            'STATUS',
            'CURRENT_STOCK',
        ];
    }

    public function map($sku): array
    {
        return [
            $sku->sku,
            $sku->article,
            $sku->product_name,
            $sku->version,
            $sku->sub_version ?? '-',
            $sku->size_category,
            $sku->size,
            $sku->size_token ?? '-',
            $sku->price,
            $sku->cost_price,
            $sku->standard_weight_gram,
            $sku->min_stock,
            $sku->status,
            $sku->current_stock ?? 0,
        ];
    }
}

class MasterSkuController extends Controller
{
    private const IMPORT_CACHE_MINUTES = 60;

    private const SIDE_CACHE_KEY = 'master-skus.index.side.v1';

    private const SIDE_CACHE_SECONDS = 30;

    public function index(Request $request)
    {
        // Group by product_name + version (lebih akurat daripada article)
        $articleQuery = DB::table('master_skus')
            ->select(
                'master_skus.product_name',
                'master_skus.version',
                'master_skus.sub_version',
                'master_skus.size_category',
                'master_skus.status',
                DB::raw('COUNT(DISTINCT master_skus.sku) as size_count'),
                DB::raw('COALESCE(SUM(stock_actives.qty), 0) as total_stock'),
                DB::raw('MIN(master_skus.min_stock) as min_stock'),
                DB::raw('GROUP_CONCAT(DISTINCT master_skus.article ORDER BY master_skus.article SEPARATOR ", ") as articles'),
                DB::raw('GROUP_CONCAT(DISTINCT master_skus.size ORDER BY master_skus.size SEPARATOR ", ") as sizes')
            )
            ->leftJoin('stock_actives', 'master_skus.sku', '=', 'stock_actives.sku')
            ->where('master_skus.status', 'AKTIF')
            ->groupBy(
                'master_skus.product_name',
                'master_skus.version',
                'master_skus.sub_version',
                'master_skus.size_category',
                'master_skus.status'
            );

        // Filter search
        if ($request->filled('search')) {
            $search = $request->search;
            $articleQuery->where(function ($q) use ($search) {
                $q->where('master_skus.product_name', 'like', "%{$search}%")
                    ->orWhere('master_skus.article', 'like', "%{$search}%")
                    ->orWhere('master_skus.version', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $articleQuery->where('master_skus.status', $request->status);
        }

        if ($request->filled('size_category')) {
            $articleQuery->where('master_skus.size_category', $request->size_category);
        }

        $articles = $articleQuery->orderBy('master_skus.product_name')->paginate(20);

        // Ringkasan (kartu angka, Top 10, stok menipis) tidak bergantung pada filter. Saat pencarian
        // langsung (setiap ketikan memuat ulang daftar) dipakai hasil terakhir yang disimpan maksimal
        // 30 detik, jadi mengetik tidak menjalankan ulang query agregat. Buka/muat ulang halaman selalu segar.
        $side = $request->header('X-Live-Search')
            ? Cache::get(self::SIDE_CACHE_KEY) ?? $this->sidePanels()
            : $this->sidePanels();
        ['stats' => $stats, 'topProducts' => $topProducts, 'lowStockProducts' => $lowStockProducts] = $side;

        $recentImports = MasterSkuRemoval::recentImports();

        return view('admin.master-skus.index', compact('articles', 'stats', 'topProducts', 'lowStockProducts', 'recentImports'));
    }

    /**
     * Kartu angka, Top 10 stok terbanyak, dan daftar stok menipis di halaman Master SKU.
     * Stok per SKU dijumlahkan sekali (subquery GROUP BY), bukan subquery SUM untuk setiap baris SKU.
     */
    private function sidePanels(): array
    {
        $stockPerSku = DB::table('stock_actives')
            ->select('sku', DB::raw('SUM(qty) as qty'))
            ->groupBy('sku');

        $counts = DB::table('master_skus')
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status = 'AKTIF' THEN 1 ELSE 0 END) as aktif")
            ->selectRaw("SUM(CASE WHEN status = 'NONAKTIF' THEN 1 ELSE 0 END) as nonaktif")
            ->first();

        $stats = [
            'total' => (int) $counts->total,
            'aktif' => (int) $counts->aktif,
            'nonaktif' => (int) $counts->nonaktif,
            'low_stock' => DB::table('master_skus')
                ->leftJoinSub($stockPerSku, 'stock', 'stock.sku', '=', 'master_skus.sku')
                ->where('master_skus.status', 'AKTIF')
                ->where('master_skus.min_stock', '>', 0)
                ->whereRaw('COALESCE(stock.qty, 0) <= master_skus.min_stock')
                ->count(),
        ];

        // Top 10 Stok Terbanyak
        $topProducts = DB::table('master_skus')
            ->select(
                'master_skus.product_name',
                'master_skus.version',
                DB::raw('COALESCE(SUM(stock_actives.qty), 0) as total_stock')
            )
            ->leftJoin('stock_actives', 'master_skus.sku', '=', 'stock_actives.sku')
            ->where('master_skus.status', 'AKTIF')
            ->groupBy('master_skus.product_name', 'master_skus.version')
            ->orderByDesc('total_stock')
            ->limit(10)
            ->get();

        // Low Stock
        $lowStockProducts = DB::table('master_skus')
            ->select(
                'master_skus.product_name',
                'master_skus.version',
                DB::raw('COALESCE(SUM(stock_actives.qty), 0) as total_stock'),
                DB::raw('MIN(master_skus.min_stock) as min_stock')
            )
            ->leftJoin('stock_actives', 'master_skus.sku', '=', 'stock_actives.sku')
            ->where('master_skus.status', 'AKTIF')
            ->whereRaw('master_skus.min_stock > 0')
            ->groupBy('master_skus.product_name', 'master_skus.version')
            ->havingRaw('COALESCE(SUM(stock_actives.qty), 0) <= MIN(master_skus.min_stock)')
            ->orderBy('total_stock')
            ->limit(20)
            ->get();

        $side = compact('stats', 'topProducts', 'lowStockProducts');
        Cache::put(self::SIDE_CACHE_KEY, $side, self::SIDE_CACHE_SECONDS);

        return $side;
    }

    /**
     * Size satu baris di daftar Master SKU. Baris dikelompokkan per nama produk + versi + sub versi +
     * kategori size, jadi detailnya juga harus memakai keempatnya. Tanpa itu, produk yang punya size
     * Dewasa dan Kids tampil dobel: baris KIDS ikut berisi size Dewasa (dan sebaliknya).
     */
    public function getArticleSkus(Request $request, $productName, $version)
    {
        $category = $request->query('kategori');
        $subVersion = (string) $request->query('sub', '');

        $skus = MasterSku::select('master_skus.*')
            ->selectRaw('COALESCE((SELECT SUM(qty) FROM stock_actives WHERE stock_actives.sku = master_skus.sku), 0) as current_stock')
            ->where('master_skus.product_name', $productName)
            ->where('master_skus.version', $version)
            ->where('master_skus.status', 'AKTIF')
            ->when($category !== null && $category !== '', fn ($q) => $q->where('master_skus.size_category', $category))
            ->when($request->has('sub'), fn ($q) => $subVersion === ''
                ? $q->where(fn ($w) => $w->whereNull('master_skus.sub_version')->orWhere('master_skus.sub_version', ''))
                : $q->where('master_skus.sub_version', $subVersion))
            ->orderBy('master_skus.size')
            ->get();

        return response()->json($skus);
    }

    /**
     * Form SKU baru. Dari alur cepat (pratinjau import, denah rak, SKU Terhambat) kodenya sudah terisi:
     * ?kode=GOTHIC-BLK-M&nama=Gothic Hitam M&kembali=/halaman-asal
     */
    public function create(Request $request)
    {
        $code = trim((string) $request->query('kode'));
        $prefill = $code !== '' ? UnregisteredSku::guessFields($code, $request->query('nama') ?: UnregisteredSku::where('code', SkuAlias::normalize($code))->value('product_name')) : [];

        return view('admin.master-skus.create', [
            'prefill' => $prefill,
            'fromCode' => $code !== '' ? SkuAlias::normalize($code) : null,
            'returnTo' => $this->safeReturn($request->query('kembali')),
        ]);
    }

    /** Hanya alamat di aplikasi ini ("/..."), bukan situs lain */
    private function safeReturn(?string $url): ?string
    {
        return $url && str_starts_with($url, '/') && !str_starts_with($url, '//') && !str_contains($url, '\\') ? $url : null;
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'sku' => 'required|string|unique:master_skus,sku|max:50',
            'article' => 'required|string|max:100',
            'product_name' => 'required|string|max:255',
            'version' => 'required|string|max:50',
            'sub_version' => 'nullable|string|max:50',
            'size_category' => 'required|in:DEWASA,KIDS,TEENS',
            'size' => 'required|string|max:20',
            'size_token' => 'nullable|string|max:50',
            'price' => 'required|integer|min:0',
            'cost_price' => 'nullable|integer|min:0',
            'standard_weight_gram' => 'required|integer|min:0',
            'min_stock' => 'required|integer|min:0',
            'status' => 'required|in:AKTIF,NONAKTIF',
        ]);

        $validated['cost_price'] = (int) ($validated['cost_price'] ?? 0);
        $request->validate(['from_code' => ['nullable', 'string', 'max:100'], 'return_to' => ['nullable', 'string', 'max:500']]);

        try {
            DB::transaction(function () use ($validated) {
                MasterSku::create($validated);
            });

            $message = "SKU {$validated['sku']} berhasil ditambahkan!";
            // Dibuat dari kode marketplace yang berbeda: kode itu langsung dipetakan ke SKU baru
            $fromCode = SkuAlias::normalize($request->input('from_code'));
            if ($fromCode !== '' && $fromCode !== SkuAlias::normalize($validated['sku']) && !SkuAlias::map($fromCode, $validated['sku'], auth()->id())) {
                $message .= " Kode {$fromCode} sekarang dibaca sebagai {$validated['sku']}.";
            }

            $returnTo = $this->safeReturn($request->input('return_to'));
            return ($returnTo ? redirect($returnTo) : redirect()->route('master-skus.index'))->with('success', $message);
        } catch (\Exception $e) {
            return back()->withErrors(['error' => 'Gagal menambah SKU: ' . safe_error_message($e)])->withInput();
        }
    }

    public function edit($id)
    {
        $sku = MasterSku::findOrFail($id);
        $relatedVariants = MasterSku::where('article', $sku->article)
            ->where('id', '!=', $sku->id)
            ->where('status', 'AKTIF')
            ->orderBy('size')
            ->get();
        $currentStock = StockActive::where('sku', $sku->sku)->sum('qty');
        $stockLocations = StockActive::where('sku', $sku->sku)->orderBy('bin_code')->get();

        return view('admin.master-skus.edit', compact('sku', 'relatedVariants', 'currentStock', 'stockLocations'));
    }

    public function update(Request $request, $id)
    {
        $sku = MasterSku::findOrFail($id);
        $validated = $request->validate([
            'sku' => 'required|string|max:50|unique:master_skus,sku,' . $sku->id,
            'article' => 'required|string|max:100',
            'product_name' => 'required|string|max:255',
            'version' => 'required|string|max:50',
            'sub_version' => 'nullable|string|max:50',
            'size_category' => 'required|in:DEWASA,KIDS,TEENS',
            'size' => 'required|string|max:20',
            'size_token' => 'nullable|string|max:50',
            'price' => 'required|integer|min:0',
            'cost_price' => 'nullable|integer|min:0',
            'standard_weight_gram' => 'required|integer|min:0',
            'min_stock' => 'required|integer|min:0',
            'status' => 'required|in:AKTIF,NONAKTIF',
        ]);

        $validated['cost_price'] = (int) ($validated['cost_price'] ?? 0);

        try {
            DB::transaction(function () use ($sku, $validated) {
                $sku->update($validated);
            });
            return redirect()->route('master-skus.index')->with('success', 'SKU diperbarui.');
        } catch (\Exception $e) {
            return back()->withErrors(['error' => 'Gagal mengupdate SKU: ' . safe_error_message($e)])->withInput();
        }
    }

    /** Kolom yang diisi per size di form edit produk */
    private const PRODUCT_SIZE_FIELDS = ['size', 'size_token', 'price', 'cost_price', 'standard_weight_gram', 'min_stock', 'status'];

    /**
     * Semua SKU satu produk: nama produk + versi + sub versi + kategori size, sama dengan
     * pengelompokan di daftar Master SKU. Size NONAKTIF ikut supaya bisa diaktifkan lagi.
     */
    private function productSkus(string $productName, string $version, string $subVersion, string $category)
    {
        return MasterSku::where('product_name', $productName)
            ->where('version', $version)
            ->where('size_category', $category)
            ->when($subVersion === '',
                fn ($q) => $q->where(fn ($w) => $w->whereNull('sub_version')->orWhere('sub_version', '')),
                fn ($q) => $q->where('sub_version', $subVersion))
            ->get()
            ->sortBy(fn (MasterSku $sku) => [self::sizeOrder($sku->size), $sku->size])
            ->values();
    }

    /** Urutan size yang biasa dipakai (S, M, L, XL, ...); size lain di belakang */
    private static function sizeOrder(?string $size): int
    {
        $order = ['XXS', 'XS', 'S', 'M', 'L', 'XL', 'XXL', '2XL', 'XXXL', '3XL', '4XL', '5XL'];
        $index = array_search(strtoupper(trim((string) $size)), $order, true);

        return $index === false ? 100 : $index;
    }

    /** Form edit semua size satu produk sekaligus */
    public function editProduct(Request $request)
    {
        $group = $request->validate([
            'nama' => ['required', 'string', 'max:255'],
            'versi' => ['nullable', 'string', 'max:50'],
            'sub' => ['nullable', 'string', 'max:50'],
            'kategori' => ['required', 'string', 'max:20'],
        ]);
        $group = ['nama' => $group['nama'], 'versi' => (string) ($group['versi'] ?? ''), 'sub' => (string) ($group['sub'] ?? ''), 'kategori' => $group['kategori']];

        $skus = $this->productSkus($group['nama'], $group['versi'], $group['sub'], $group['kategori']);
        abort_if($skus->isEmpty(), 404);

        $stock = StockActive::whereIn('sku', $skus->pluck('sku'))->groupBy('sku')->selectRaw('sku, SUM(qty) as qty')->pluck('qty', 'sku');
        $articles = $skus->pluck('article')->unique()->values();

        return view('admin.master-skus.edit-product', [
            'group' => $group,
            'skus' => $skus,
            'stock' => $stock,
            'first' => $skus->first(),
            // Article dipakai bersama kalau semua size sama; kalau berbeda, kosongkan agar tidak diubah
            'sharedArticle' => $articles->count() === 1 ? $articles->first() : null,
            'articleList' => $articles->implode(', '),
        ]);
    }

    /** Simpan semua size satu produk dalam satu transaksi */
    public function updateProduct(Request $request)
    {
        $validated = $request->validate([
            'group.nama' => ['required', 'string', 'max:255'],
            'group.versi' => ['nullable', 'string', 'max:50'],
            'group.sub' => ['nullable', 'string', 'max:50'],
            'group.kategori' => ['required', 'string', 'max:20'],
            'product_name' => ['required', 'string', 'max:255'],
            'article' => ['nullable', 'string', 'max:100'],
            'version' => ['required', 'string', 'max:50'],
            'sub_version' => ['nullable', 'string', 'max:50'],
            'size_category' => ['required', 'in:DEWASA,KIDS,TEENS'],
            'sizes' => ['required', 'array', 'min:1', 'max:50'],
            'sizes.*.size' => ['required', 'string', 'max:20'],
            'sizes.*.size_token' => ['nullable', 'string', 'max:50'],
            'sizes.*.price' => ['required', 'integer', 'min:0'],
            'sizes.*.cost_price' => ['nullable', 'integer', 'min:0'],
            'sizes.*.standard_weight_gram' => ['required', 'integer', 'min:0'],
            'sizes.*.min_stock' => ['required', 'integer', 'min:0'],
            'sizes.*.status' => ['required', 'in:AKTIF,NONAKTIF'],
        ], [
            'sizes.*.size.required' => 'Size wajib diisi di setiap baris.',
            'sizes.*.price.required' => 'Harga jual wajib diisi di setiap size.',
            'sizes.*.standard_weight_gram.required' => 'Berat wajib diisi di setiap size.',
            'sizes.*.min_stock.required' => 'Stok minimum wajib diisi di setiap size.',
        ]);

        $group = $validated['group'];
        $skus = $this->productSkus($group['nama'], (string) ($group['versi'] ?? ''), (string) ($group['sub'] ?? ''), $group['kategori'])->keyBy('id');
        $posted = $validated['sizes'];

        // Hanya SKU milik produk ini yang boleh diubah lewat form ini
        $unknown = array_diff(array_keys($posted), $skus->keys()->all());
        if ($skus->isEmpty() || $unknown) {
            return back()->withInput()->withErrors(['sizes' => 'Data size sudah berubah sejak halaman dibuka. Muat ulang halaman ini lalu coba lagi.']);
        }

        $sizes = collect($posted)->map(fn ($row) => strtoupper(trim($row['size'])));
        if ($sizes->duplicates()->isNotEmpty()) {
            return back()->withInput()->withErrors(['sizes' => 'Size ' . $sizes->duplicates()->unique()->implode(', ') . ' dipakai lebih dari sekali. Setiap SKU harus punya size berbeda.']);
        }

        $shared = [
            'product_name' => trim($validated['product_name']),
            'version' => trim($validated['version']),
            'sub_version' => ($sub = trim((string) ($validated['sub_version'] ?? ''))) === '' ? null : $sub,
            'size_category' => $validated['size_category'],
        ];
        $article = trim((string) ($validated['article'] ?? ''));
        if ($article !== '') {
            $shared['article'] = $article;
        }

        // Nama/versi/kategori diganti ke produk yang sudah ada: size-nya tidak boleh bentrok
        $clash = $this->productSkus($shared['product_name'], $shared['version'], (string) $shared['sub_version'], $shared['size_category'])
            ->reject(fn (MasterSku $sku) => isset($posted[$sku->id]))
            ->filter(fn (MasterSku $sku) => $sizes->contains(strtoupper(trim($sku->size))));
        if ($clash->isNotEmpty()) {
            return back()->withInput()->withErrors(['product_name' => 'Produk dengan nama, versi, dan kategori ini sudah punya size '
                . $clash->pluck('size')->implode(', ') . ' (' . $clash->pluck('sku')->implode(', ') . '). Pakai nama atau versi lain.']);
        }

        $old = [];
        $new = [];
        DB::transaction(function () use ($skus, $posted, $shared, &$old, &$new) {
            foreach ($posted as $id => $row) {
                $sku = $skus[$id];
                $values = $shared + collect($row)->only(self::PRODUCT_SIZE_FIELDS)->all();
                $values['size'] = trim($values['size']);
                $values['size_token'] = ($token = trim((string) ($values['size_token'] ?? ''))) === '' ? null : $token;
                $values['cost_price'] = (int) ($values['cost_price'] ?? 0);

                $sku->fill($values);
                $dirty = $sku->getDirty();
                if (!$dirty) {
                    continue;
                }
                $old[$sku->sku] = array_intersect_key($sku->getOriginal(), $dirty);
                $new[$sku->sku] = $dirty;
                $sku->save();
            }

            if ($new) {
                AuditTrail::create([
                    'user_id' => auth()->id(),
                    'action' => 'UPDATE',
                    'module' => 'MASTER_SKU',
                    'old_values' => $old,
                    'new_values' => ['produk' => $shared['product_name'], 'sku' => $new],
                    'ip_address' => request()->ip(),
                ]);
            }
        });

        $redirect = redirect()->route('master-skus.product.edit', [
            'nama' => $shared['product_name'],
            'versi' => $shared['version'],
            'sub' => (string) $shared['sub_version'],
            'kategori' => $shared['size_category'],
        ]);

        return $new
            ? $redirect->with('success', count($new) . ' dari ' . count($posted) . ' size diperbarui (' . $this->skuList(array_keys($new)) . ').')
            : $redirect->with('success', 'Tidak ada perubahan.');
    }

    public function destroy(Request $request, $id)
    {
        $sku = MasterSku::findOrFail($id);

        return $this->removeSkus($request, [$sku->sku]);
    }

    /**
     * Hapus beberapa SKU sekaligus (dari daftar size satu produk). SKU yang sudah dipakai
     * di order, PO, retur, atau pergerakan stok tidak dihapus.
     */
    public function bulkDestroy(Request $request)
    {
        $validated = $request->validate([
            'skus' => ['required', 'array', 'min:1', 'max:500'],
            'skus.*' => ['required', 'string', 'max:50'],
        ]);

        return $this->removeSkus($request, $validated['skus']);
    }

    private function removeSkus(Request $request, array $skus)
    {
        try {
            $result = DB::transaction(fn () => MasterSkuRemoval::remove(
                $skus,
                auth()->id(),
                $request->ip(),
                'HAPUS-SKU-' . now()->format('YmdHis'),
                'SKU dihapus dari Master SKU'
            ));
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal menghapus SKU: ' . safe_error_message($e));
        }

        if ($result['removed']) {
            AuditTrail::create([
                'user_id' => auth()->id(),
                'action' => 'DELETE',
                'module' => 'MASTER_SKU',
                'new_values' => ['removed' => $result['removed'], 'kept' => $result['kept']],
                'ip_address' => $request->ip(),
            ]);
        }

        $message = $result['removed'] ? count($result['removed']) . ' SKU dihapus (' . $this->skuList($result['removed']) . ').' : '';
        if ($result['kept']) {
            $kept = collect($result['kept'])->map(fn ($reason, $sku) => "{$sku} {$reason}")->take(5)->implode('; ');
            $note = ' Tidak dihapus karena sudah dipakai: ' . $kept . (count($result['kept']) > 5 ? '; dan lainnya' : '')
                . '. Ubah statusnya jadi NONAKTIF kalau tidak dipakai lagi.';

            return back()->with($result['removed'] ? 'success' : 'error', trim($message . $note));
        }

        return $result['removed']
            ? back()->with('success', $message)
            : back()->with('error', 'SKU tidak ditemukan.');
    }

    private function skuList(array $skus): string
    {
        return implode(', ', array_slice($skus, 0, 5)) . (count($skus) > 5 ? ', dan lainnya' : '');
    }

    /** Pratinjau pembatalan satu import Master SKU */
    public function undoImportPreview(AuditTrail $audit)
    {
        abort_unless($audit->module === 'MASTER_SKU' && $audit->action === 'IMPORT', 404);

        $plan = MasterSkuRemoval::plan($audit);
        $undone = in_array($plan['reference'], MasterSkuRemoval::undoneReferences(), true);

        return view('admin.master-skus.import-undo', [
            'import' => $audit->load('user'),
            'plan' => $plan,
            'undone' => $undone,
            'hasWork' => !$undone && MasterSkuRemoval::hasWork($plan),
        ]);
    }

    /** Batalkan satu import Master SKU */
    public function undoImport(Request $request, AuditTrail $audit)
    {
        abort_unless($audit->module === 'MASTER_SKU' && $audit->action === 'IMPORT', 404);

        try {
            $done = DB::transaction(fn () => MasterSkuRemoval::undoImport($audit, auth()->id(), $request->ip()));
        } catch (\RuntimeException $e) {
            return redirect()->route('master-skus.import.undo', $audit)->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Batal import Master SKU gagal', ['error' => $e->getMessage()]);
            return redirect()->route('master-skus.import.undo', $audit)->with('error', 'Gagal membatalkan import: ' . safe_error_message($e));
        }

        $parts = array_filter([
            $done['removed'] ? "{$done['removed']} SKU dihapus" : null,
            $done['stock'] ? "stok {$done['stock']} SKU dikembalikan" : null,
            $done['fields'] ? "data produk {$done['fields']} SKU dikembalikan" : null,
        ]);
        $message = "Import {$done['reference']} dibatalkan" . ($parts ? ': ' . implode(', ', $parts) : '') . '.';
        if ($done['kept']) {
            $message .= ' ' . count($done['kept']) . ' SKU baru tidak dihapus karena sudah dipakai (' . $this->skuList(array_keys($done['kept'])) . ').';
        }
        $released = WaitingStock::release(auth()->id(), $request->ip());

        return redirect()->route('master-skus.index')->with('success', $message . WaitingStock::releasedMessage($released));
    }

    public function export()
    {
        return Excel::download(new MasterSkuExport, 'MasterSKU_' . date('Ymd') . '.xlsx');
    }

    /**
     * Import ulang langkah 1: baca file lalu tampilkan pratinjau perubahan dibanding data saat ini.
     */
    public function import(Request $request, MasterSkuSync $sync)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv,txt|max:10240',
        ], [
            'file.mimes' => 'File harus Excel (.xlsx/.xls) atau CSV.',
        ]);

        set_time_limit(300);

        try {
            $result = $sync->compare($sync->parse($request->file('file')->getRealPath()));
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Import Master SKU: file tidak bisa dibaca', ['error' => $e->getMessage()]);
            return back()->with('error', 'File tidak bisa dibaca: ' . safe_error_message($e));
        }

        if (!$result['rows']) {
            return back()->with('error', 'Tidak ada baris SKU di file ini.');
        }

        $token = (string) Str::uuid();
        $fileName = $request->file('file')->getClientOriginalName();
        Cache::put($this->importCacheKey($token), $result + ['fileName' => $fileName], now()->addMinutes(self::IMPORT_CACHE_MINUTES));

        return view('admin.master-skus.import-preview', $result + [
            'token' => $token,
            'fileName' => $fileName,
            'summary' => MasterSkuSync::summary($result['rows']),
            'hasWork' => MasterSkuSync::hasWork($result['rows']),
        ]);
    }

    /**
     * Import ulang langkah 2: simpan perubahan yang sudah ditinjau.
     */
    public function storeImport(Request $request, MasterSkuSync $sync)
    {
        $validated = $request->validate(['token' => ['required', 'string']]);

        $cached = Cache::pull($this->importCacheKey($validated['token']));
        if (!$cached) {
            return redirect()->route('master-skus.index')->with('error', 'Pratinjau sudah kedaluwarsa. Upload ulang filenya.');
        }

        try {
            $done = DB::transaction(fn () => $sync->apply($cached['rows'], auth()->id(), $request->ip(), $cached['fileName']));
        } catch (\Throwable $e) {
            Log::error('Import Master SKU gagal disimpan', ['error' => $e->getMessage()]);
            return redirect()->route('master-skus.index')->with('error', 'Gagal menyimpan import: ' . safe_error_message($e));
        }

        $parts = array_filter([
            $done['new'] ? "{$done['new']} SKU baru" : null,
            $done['up'] ? "{$done['up']} SKU stoknya bertambah" : null,
            $done['down'] ? "{$done['down']} SKU stoknya berkurang" : null,
            $done['changed'] ? "{$done['changed']} SKU data produknya diperbarui" : null,
        ]);
        $message = $parts
            ? 'Import selesai: ' . implode(', ', $parts) . ". Perubahan stok tercatat di Laporan Pergerakan Stok dengan referensi {$done['reference']}."
            : 'Import selesai, tidak ada perubahan.';

        return redirect()->route('master-skus.index')->with('success', $message);
    }

    private function importCacheKey(string $token): string
    {
        return 'master-sku-import:' . auth()->id() . ':' . $token;
    }
}
