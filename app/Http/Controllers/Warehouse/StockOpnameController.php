<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\StockActive;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Models\StockMovement;
use App\Models\AuditTrail;
use App\Models\MasterSku;
use App\Models\Warehouse;
use App\Models\WarehouseRack;
use Illuminate\Http\Request;
use App\Services\WaitingStock;
use App\Services\OpnameListCorrection;
use Illuminate\Support\Facades\DB;

class StockOpnameController extends Controller
{
    /** Opname yang masih terbuka: raknya tidak boleh ikut opname lain */
    private const OPEN_STATUSES = ['DRAFT', 'IN_PROGRESS', 'SUBMITTED'];

    /** Yang boleh menyetujui opname (stok baru disesuaikan setelah disetujui) */
    public const MANAGER_ROLES = ['OWNER', 'SUPERVISOR'];

    public function index(Request $request)
    {
        $opnames = StockOpname::with(['creator:id,name', 'warehouse:id,name'])
            ->withCount('items')
            ->withCount(['items as counted_count' => fn ($q) => $q->whereNotNull('physical_qty')])
            ->withCount(['items as diff_count' => fn ($q) => $q->whereNotNull('physical_qty')->where('difference', '!=', 0)])
            ->when($request->filled('search'), fn ($q) => $q->where('opname_number', 'like', "%{$request->search}%"))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            ->orderBy('created_at', 'desc')
            ->paginate(15)
            ->withQueryString();

        return view('warehouse.opname.index', compact('opnames'));
    }

    /** Cakupan produk saat membuat opname */
    public const PRODUCT_SCOPES = [
        'ALL' => 'Semua produk',
        'ONE' => 'Satu produk',
        'SOME' => 'Beberapa produk',
    ];

    public function create()
    {
        $warehouses = Warehouse::where('status', 'AKTIF')->get();
        $openOpnames = $this->openOpnames();

        // Rak dari denah + rak yang muncul di lokasi stok, beserta jumlah lokasi berisi barang.
        // Rak terkunci hanya jika sedang dihitung opname untuk semua produk.
        $binsPerRack = StockActive::where('qty', '>', 0)->pluck('bin_code')
            ->groupBy(fn ($bin) => WarehouseRack::codeFromBin($bin))
            ->map->count();
        $racks = WarehouseRack::orderBy('code')->pluck('code')
            ->merge($binsPerRack->keys())
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->map(fn ($code) => [
                'code' => $code,
                'bins' => $binsPerRack[$code] ?? 0,
                'busy' => $openOpnames->contains(fn ($o) => !$o->skus && $o->overlaps([$code], [])),
            ]);

        $products = $this->productOptions();

        return view('warehouse.opname.create', compact('warehouses', 'racks', 'products', 'openOpnames'));
    }

    /** Pilihan produk: SKU aktif beserta total stok dan jumlah lokasinya */
    private function productOptions()
    {
        return MasterSku::where('master_skus.status', 'AKTIF')
            ->leftJoin('stock_actives', fn ($join) => $join->on('stock_actives.sku', '=', 'master_skus.sku')->where('stock_actives.qty', '>', 0))
            ->groupBy('master_skus.sku', 'master_skus.product_name', 'master_skus.size')
            ->orderBy('master_skus.sku')
            ->get([
                'master_skus.sku',
                'master_skus.product_name',
                'master_skus.size',
                DB::raw('COALESCE(SUM(stock_actives.qty), 0) as stock'),
                DB::raw('COUNT(stock_actives.id) as bins'),
            ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'scope' => ['nullable', 'in:' . implode(',', array_keys(self::PRODUCT_SCOPES))],
            'skus' => ['nullable', 'array'],
            'skus.*' => ['nullable', 'string', 'max:255'],
            'racks' => ['nullable', 'array'],
            'racks.*' => ['string', 'max:20'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $racks = collect($validated['racks'] ?? [])->map(fn ($r) => strtoupper(trim($r)))->filter()->unique()->sort()->values()->all();

        $scope = $validated['scope'] ?? 'ALL';
        // Pilihan dari daftar berbentuk "SKU — nama produk"; ambil kodenya saja
        $skus = $scope === 'ALL' ? [] : collect($validated['skus'] ?? [])
            ->map(fn ($sku) => strtoupper(trim(explode(' — ', (string) $sku)[0])))
            ->filter()->unique()->sort()->values()->all();

        if ($scope !== 'ALL' && !$skus) {
            return back()->withInput()->with('error', 'Pilih produk (SKU) yang mau dihitung.');
        }
        if ($scope === 'ONE' && count($skus) > 1) {
            return back()->withInput()->with('error', 'Opname satu produk hanya boleh berisi satu SKU. Pilih "Beberapa produk" untuk lebih dari satu.');
        }
        $unknown = array_diff($skus, MasterSku::whereIn('sku', $skus)->pluck('sku')->all());
        if ($unknown) {
            return back()->withInput()->with('error', 'SKU tidak terdaftar di Master SKU: ' . implode(', ', $unknown) . '.');
        }

        // Barang yang sama (rak dan produk beririsan) hanya boleh dihitung oleh satu opname yang masih terbuka
        $clash = $this->openOpnames()->first(fn ($o) => $o->overlaps($racks, $skus));
        if ($clash) {
            return back()->withInput()->with('error', "Masih ada opname yang belum selesai untuk barang yang sama ({$clash->opname_number}: {$clash->scope_label}). Selesaikan atau hapus opname itu dulu.");
        }

        $stocks = StockActive::where('qty', '>', 0)
            ->when($skus, fn ($q) => $q->whereIn('sku', $skus))
            ->orderBy('bin_code')->orderBy('sku')->get();
        if ($racks) {
            $stocks = $stocks->filter(fn ($stock) => in_array(WarehouseRack::codeFromBin($stock->bin_code), $racks));
        }

        if ($stocks->isEmpty()) {
            $where = $racks ? 'di rak yang dipilih' : 'di gudang';
            return back()->withInput()->with('error', $skus
                ? "Produk yang dipilih tidak punya stok {$where}. Barang yang ditemukan di rak bisa ditambahkan dari opname lain yang mencakup rak itu."
                : 'Tidak ada stok di rak yang dipilih.');
        }

        try {
            $opname = DB::transaction(function () use ($validated, $racks, $skus, $stocks) {
                $opname = StockOpname::create([
                    'warehouse_id' => $validated['warehouse_id'],
                    'rack_codes' => $racks ? implode(',', $racks) : null,
                    'sku_codes' => $skus ? implode(',', $skus) : null,
                    'status' => 'DRAFT',
                    'created_by' => auth()->id(),
                    'notes' => $validated['notes'] ?? null,
                ]);

                foreach ($stocks as $stock) {
                    StockOpnameItem::create([
                        'stock_opname_id' => $opname->id,
                        'sku' => $stock->sku,
                        'bin_code' => $stock->bin_code,
                        'system_qty' => $stock->qty,
                        'physical_qty' => null,
                        'difference' => 0,
                    ]);
                }

                return $opname;
            });

            return redirect()->route('gudang.opname.show', $opname->id)
                ->with('success', "Opname {$opname->opname_number} dibuat ({$stocks->count()} lokasi). Klik Mulai Opname untuk mulai menghitung.");
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Gagal membuat Stock Opname: ' . safe_error_message($e));
        }
    }

    public function show(Request $request, $id)
    {
        $opname = StockOpname::with(['creator:id,name', 'submitter:id,name', 'approver:id,name', 'warehouse:id,name'])->findOrFail($id);

        // Ringkasan dihitung dari semua item, bukan hanya halaman yang tampil
        $summary = [
            'total' => $opname->items()->count(),
            'counted' => $opname->items()->whereNotNull('physical_qty')->count(),
            'diff' => $opname->items()->whereNotNull('physical_qty')->where('difference', '!=', 0)->count(),
        ];

        // Pilihan rak untuk menyaring daftar, supaya staf bisa menghitung rak per rak
        $rackFilter = strtoupper((string) $request->query('rak', ''));
        $racksInOpname = $opname->items()->distinct()->pluck('bin_code')
            ->map(fn ($bin) => WarehouseRack::codeFromBin($bin))->unique()->sort()->values();

        $items = $opname->items()
            ->with('masterSku:sku,product_name,size')
            ->when($rackFilter !== '', function ($q) use ($opname, $rackFilter) {
                $bins = $opname->items()->distinct()->pluck('bin_code')
                    ->filter(fn ($bin) => WarehouseRack::codeFromBin($bin) === $rackFilter);
                $q->whereIn('bin_code', $bins);
            })
            ->orderBy('bin_code')
            ->orderBy('sku')
            ->paginate(50)
            ->withQueryString();

        // Koreksi daftar (tambah/ganti/hapus SKU, hapus baris) selama opname belum dikirim atau selesai
        $editable = in_array($opname->status, OpnameListCorrection::EDITABLE_STATUSES, true);
        $canRemove = $editable && auth()->user()->canCancelWorkOf($opname->created_by);
        $scopeSkus = collect();
        $products = collect();
        if ($editable && $opname->skus) {
            $rows = $opname->items()->get(['sku', 'physical_qty'])->groupBy('sku');
            $names = MasterSku::whereIn('sku', $opname->skus)->get(['sku', 'product_name', 'size'])->keyBy('sku');
            $scopeSkus = collect($opname->skus)->map(fn ($sku) => [
                'sku' => $sku,
                'name' => trim(($names[$sku]->product_name ?? '-') . ' ' . ($names[$sku]->size ?? '')),
                'rows' => ($rows[$sku] ?? collect())->count(),
                'counted' => ($rows[$sku] ?? collect())->whereNotNull('physical_qty')->count(),
                'counted_qty' => (int) ($rows[$sku] ?? collect())->sum('physical_qty'),
            ]);
            $products = $this->productOptions();
        }

        return view('warehouse.opname.show', compact('opname', 'items', 'summary', 'racksInOpname', 'rackFilter', 'editable', 'canRemove', 'scopeSkus', 'products'));
    }

    /**
     * Barang ditemukan di rak tapi tidak ada di daftar opname: tambahkan dengan stok sistem saat ini (biasanya 0).
     */
    public function addItem(Request $request, $id)
    {
        $opname = StockOpname::findOrFail($id);
        if ($opname->status !== 'IN_PROGRESS') {
            return back()->with('error', 'Barang hanya bisa ditambahkan saat opname sedang dihitung.');
        }

        $validated = $request->validate([
            'sku' => ['required', 'exists:master_skus,sku'],
            'bin_code' => ['required', 'string', 'max:50'],
        ], [
            'sku.exists' => 'SKU tidak terdaftar di Master SKU.',
        ]);
        $bin = strtoupper(trim($validated['bin_code']));

        if ($opname->racks && !in_array(WarehouseRack::codeFromBin($bin), $opname->racks)) {
            return back()->with('error', "Lokasi {$bin} di luar rak opname ini ({$opname->scope_label}).");
        }
        if ($opname->skus && !in_array($validated['sku'], $opname->skus, true)) {
            return back()->with('error', "{$validated['sku']} di luar produk opname ini ({$opname->scope_label}).");
        }

        if ($opname->items()->where('sku', $validated['sku'])->where('bin_code', $bin)->exists()) {
            return back()->with('error', "{$validated['sku']} di {$bin} sudah ada di daftar.");
        }

        StockOpnameItem::create([
            'stock_opname_id' => $opname->id,
            'sku' => $validated['sku'],
            'bin_code' => $bin,
            'system_qty' => (int) StockActive::where('sku', $validated['sku'])->where('bin_code', $bin)->value('qty'),
            'physical_qty' => null,
            'difference' => 0,
        ]);

        $this->audit('ADD_ITEM', $opname, ['sku' => $validated['sku'], 'bin_code' => $bin]);

        return redirect()->route('gudang.opname.show', ['id' => $opname->id, 'rak' => WarehouseRack::codeFromBin($bin)])
            ->with('success', "{$validated['sku']} di {$bin} ditambahkan. Isi stok fisiknya.");
    }

    /** Tambah SKU yang terlupa ke daftar produk opname; stok sistemnya diambil saat ini */
    public function addSku(Request $request, $id)
    {
        $validated = $request->validate(['sku' => ['required', 'string', 'max:255']], ['sku.required' => 'Pilih atau scan SKU yang mau ditambahkan.']);

        return $this->correct($id, false, function () use ($id, $validated) {
            $added = OpnameListCorrection::addSku($id, $validated['sku'], auth()->id(), request()->ip());
            $sku = strtoupper(trim(explode(' — ', $validated['sku'])[0]));

            return $added
                ? "{$sku} ditambahkan ke daftar ({$added} lokasi, stok sistem diambil sekarang)."
                : "{$sku} ditambahkan ke daftar, tapi belum ada stoknya di sistem. Jika barangnya ditemukan di rak, pakai \"Tambah barang\" setelah opname dimulai.";
        });
    }

    /** Ganti SKU yang salah pilih dengan SKU yang benar */
    public function replaceSku(Request $request, $id)
    {
        $validated = $request->validate([
            'old_sku' => ['required', 'string', 'max:255'],
            'new_sku' => ['required', 'string', 'max:255'],
            'discard_counted' => ['nullable', 'boolean'],
        ], ['new_sku.required' => 'Pilih atau scan SKU yang benar.']);

        return $this->correct($id, true, function () use ($id, $validated) {
            $result = OpnameListCorrection::replaceSku($id, $validated['old_sku'], $validated['new_sku'], (bool) ($validated['discard_counted'] ?? false), auth()->id(), request()->ip());
            $new = strtoupper(trim(explode(' — ', $validated['new_sku'])[0]));

            return "{$validated['old_sku']} diganti {$new}: {$result['removed']} lokasi lama dihapus, {$result['added']} lokasi baru ditambahkan.";
        });
    }

    /** Hapus SKU yang keliru dari daftar produk opname */
    public function removeSku(Request $request, $id)
    {
        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:255'],
            'discard_counted' => ['nullable', 'boolean'],
        ]);

        return $this->correct($id, true, function () use ($id, $validated) {
            $removed = OpnameListCorrection::removeSku($id, $validated['sku'], (bool) ($validated['discard_counted'] ?? false), auth()->id(), request()->ip());

            return "{$validated['sku']} dihapus dari daftar ({$removed} lokasi).";
        });
    }

    /** Hapus satu baris (SKU di satu lokasi) yang keliru */
    public function removeItem(Request $request, $id, $item)
    {
        $validated = $request->validate(['discard_counted' => ['nullable', 'boolean']]);

        return $this->correct($id, true, function () use ($id, $item, $validated) {
            $removed = OpnameListCorrection::removeItem($id, $item, (bool) ($validated['discard_counted'] ?? false), auth()->id(), request()->ip());

            return "{$removed->sku} di {$removed->bin_code} dihapus dari daftar.";
        });
    }

    /**
     * Jalankan koreksi daftar. Menghapus/mengganti hanya untuk pembuat opname, Admin Gudang, Supervisor, atau Owner.
     */
    private function correct($id, bool $removes, \Closure $action)
    {
        $opname = StockOpname::findOrFail($id);
        if ($removes) {
            abort_unless(auth()->user()->canCancelWorkOf($opname->created_by), 403, 'Hanya pembuat opname, Admin Gudang, Supervisor, atau Owner yang bisa menghapus atau mengganti isi daftar.');
        }

        try {
            return back()->with('success', $action());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /** Opname yang belum selesai: barang di cakupannya tidak boleh ikut opname lain */
    private function openOpnames()
    {
        return StockOpname::whereIn('status', self::OPEN_STATUSES)->orderBy('created_at')
            ->get(['id', 'opname_number', 'rack_codes', 'sku_codes', 'status']);
    }

    public function start($id)
    {
        $opname = StockOpname::findOrFail($id);
        if ($opname->status !== 'DRAFT') {
            return back()->with('error', 'Hanya opname DRAFT yang bisa dimulai.');
        }

        $opname->update(['status' => 'IN_PROGRESS', 'started_at' => now()]);
        return back()->with('success', 'Opname dimulai. Silakan input stok fisik.');
    }

    public function updatePhysicalQty(Request $request, $id)
    {
        $opname = StockOpname::findOrFail($id);
        if ($opname->status !== 'IN_PROGRESS') {
            return back()->with('error', 'Stok fisik hanya bisa diisi saat opname sedang dihitung.');
        }

        $validated = $request->validate([
            'items' => ['required', 'array'],
            'items.*.id' => ['required', 'exists:stock_opname_items,id'],
            'items.*.physical_qty' => ['required', 'integer', 'min:0'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            DB::transaction(function () use ($validated, $opname) {
                foreach ($validated['items'] as $itemData) {
                    $item = $opname->items()->findOrFail($itemData['id']);
                    $item->physical_qty = $itemData['physical_qty'];
                    $item->notes = $itemData['notes'] ?? null;
                    $item->calculateDifference();
                    $item->save();
                }
            });
            return back()->with('success', 'Data stok fisik berhasil disimpan sementara.');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menyimpan data: ' . safe_error_message($e));
        }
    }

    /**
     * Selesai menghitung. Owner/Supervisor langsung menyesuaikan stok; role lain mengirim opname
     * untuk disetujui dulu, dan stok baru berubah setelah Owner/Supervisor menyetujui.
     */
    public function complete($id)
    {
        $opname = StockOpname::findOrFail($id);
        $user = auth()->user();

        if ($opname->status !== 'IN_PROGRESS') {
            return back()->with('error', 'Hanya opname yang sedang dihitung yang bisa diselesaikan.');
        }

        $unfilled = $opname->items()->whereNull('physical_qty')->count();
        if ($unfilled > 0) {
            return back()->with('error', "Masih ada {$unfilled} item yang belum dihitung fisiknya.");
        }

        if (!$this->isManager()) {
            $opname->update(['status' => 'SUBMITTED', 'submitted_by' => $user->id, 'submitted_at' => now(), 'rejection_note' => null]);
            $this->audit('SUBMIT', $opname, ['diff_items' => $opname->items()->where('difference', '!=', 0)->count()]);

            return back()->with('success', 'Opname dikirim untuk disetujui. Stok sistem belum berubah sampai Owner/Supervisor menyetujui.');
        }

        return $this->applyAdjustments($opname, 'Stock Opname selesai. Stok sistem sudah disesuaikan.');
    }

    /** Owner/Supervisor menyetujui opname yang dikirim staf: stok disesuaikan sekarang */
    public function approve($id)
    {
        abort_unless($this->isManager(), 403, 'Hanya Owner atau Supervisor yang bisa menyetujui opname.');
        $opname = StockOpname::findOrFail($id);

        if ($opname->status !== 'SUBMITTED') {
            return back()->with('error', 'Opname ini tidak sedang menunggu persetujuan.');
        }

        return $this->applyAdjustments($opname, 'Opname disetujui. Stok sistem sudah disesuaikan.');
    }

    /** Owner/Supervisor menolak: opname kembali ke staf untuk dihitung ulang, stok tidak berubah */
    public function reject(Request $request, $id)
    {
        abort_unless($this->isManager(), 403, 'Hanya Owner atau Supervisor yang bisa menolak opname.');
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'reason.required' => 'Tulis alasan supaya staf tahu apa yang perlu dihitung ulang.',
        ]);
        $opname = StockOpname::findOrFail($id);

        if ($opname->status !== 'SUBMITTED') {
            return back()->with('error', 'Opname ini tidak sedang menunggu persetujuan.');
        }

        $opname->update(['status' => 'IN_PROGRESS', 'rejection_note' => $validated['reason']]);
        $this->audit('REJECT', $opname, ['reason' => $validated['reason']]);

        return back()->with('success', 'Opname dikembalikan ke staf untuk dihitung ulang. Stok sistem tidak berubah.');
    }

    private function applyAdjustments(StockOpname $opname, string $message)
    {
        $user = auth()->user();

        try {
            DB::transaction(function () use ($opname, $user) {
                $opname = StockOpname::lockForUpdate()->findOrFail($opname->id);
                if (!in_array($opname->status, ['IN_PROGRESS', 'SUBMITTED'], true)) {
                    throw new \RuntimeException('Opname ini sudah diproses.');
                }

                foreach ($opname->items as $item) {
                    $diff = $item->physical_qty - $item->system_qty;

                    if ($diff !== 0) {
                        // Barang yang ditemukan di lokasi baru belum punya baris stok
                        $stock = StockActive::firstOrCreate(
                            ['sku' => $item->sku, 'bin_code' => $item->bin_code],
                            ['qty' => 0, 'reserved_qty' => 0]
                        );
                        $stock = StockActive::lockForUpdate()->find($stock->id);

                        $oldQty = $stock->qty;
                        $newQty = max(0, $oldQty + $diff);

                        $stock->update([
                            'qty' => $newQty,
                            'last_movement_at' => now(),
                        ]);

                        StockMovement::create([
                            'user_id' => $user->id,
                            'sku' => $item->sku,
                            'bin_code' => $item->bin_code,
                            'type' => 'ADJUSTMENT',
                            'qty' => abs($diff),
                            'qty_before' => $oldQty,
                            'qty_after' => $newQty,
                            'reference_no' => $opname->opname_number,
                            'notes' => "Opname Adj: {$diff} (Sys: {$item->system_qty}, Phy: {$item->physical_qty})",
                            'ip_address' => request()->ip(),
                        ]);
                    }
                }

                $opname->update([
                    'status' => 'COMPLETED',
                    'completed_at' => now(),
                    'approved_by' => $user->id,
                    'rejection_note' => null,
                ]);
                $this->audit('APPROVE', $opname, ['diff_items' => $opname->items()->where('difference', '!=', 0)->count()]);
            });

            $released = WaitingStock::release($user->id, request()->ip());

            return back()->with('success', $message . WaitingStock::releasedMessage($released));
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal menyelesaikan opname: ' . safe_error_message($e));
        }
    }

    private function isManager(): bool
    {
        return in_array(auth()->user()->role, self::MANAGER_ROLES, true);
    }

    private function audit(string $action, StockOpname $opname, array $values = []): void
    {
        AuditTrail::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'module' => 'STOCK_OPNAME',
            'new_values' => json_encode(['opname_number' => $opname->opname_number, 'scope' => $opname->scope_label] + $values),
            'ip_address' => request()->ip(),
        ]);
    }

    public function destroy($id)
    {
        $opname = StockOpname::findOrFail($id);
        abort_unless(auth()->user()->canCancelWorkOf($opname->created_by), 403, 'Hanya pembuatnya, Admin Gudang, Supervisor, atau Owner yang bisa membatalkan pekerjaan ini.');
        if ($opname->status !== 'DRAFT') {
            return back()->with('error', 'Hanya DRAFT yang bisa dihapus.');
        }
        $opname->items()->delete();
        $opname->delete();
        return back()->with('success', 'Opname dihapus.');
    }
}
