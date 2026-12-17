<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\AuditTrail;
use App\Models\Order;
use App\Models\MasterSku;
use App\Models\OrderItem;
use App\Models\PackingSession;
use App\Models\SkuAlias;
use App\Models\UnregisteredSku;
use App\Http\Controllers\Admin\BlockedSkuController;
use App\Services\BigSellerOrderImport;
use App\Services\OrderCancellation;
use App\Services\OrderItemChange;
use App\Services\StockAvailability;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Import pesanan marketplace dari file ekspor BigSeller.
 * Langkah 1 upload → pratinjau (pesanan bermasalah ditandai), langkah 2 simpan pesanan yang lolos.
 */
class OrderImportController extends Controller
{
    private const CACHE_MINUTES = 60;

    public function create()
    {
        return view('warehouse.outbound.import');
    }

    public function preview(Request $request, BigSellerOrderImport $import)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120'],
        ], [
            'file.mimes' => 'File harus Excel (.xlsx/.xls) atau CSV dari ekspor BigSeller.',
        ]);

        try {
            $orders = $import->parse($request->file('file')->getRealPath());
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            return back()->with('error', 'File tidak bisa dibaca: ' . safe_error_message($e));
        }

        if (!$orders) {
            return back()->with('error', 'Tidak ada pesanan di file ini.');
        }

        $token = (string) Str::uuid();
        $fileName = $request->file('file')->getClientOriginalName();
        $this->recordUnregistered($orders, $fileName);
        Cache::put($this->cacheKey($token), compact('orders', 'fileName'), now()->addMinutes(self::CACHE_MINUTES));

        return $this->previewView($orders, $token, $fileName);
    }

    /**
     * Isi resi saja dari file ekspor BigSeller, tanpa pratinjau: dipakai dari layar packing gabungan saat
     * pesanan diimpor sebelum BigSeller mengeluarkan resinya. Hanya resi yang masih kosong yang diisi;
     * pesanan baru, perubahan item, dan pembatalan tetap lewat Import BigSeller biasa.
     */
    public function resiOnly(Request $request, BigSellerOrderImport $import)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120'],
        ], [
            'file.required' => 'Pilih file ekspor pesanan BigSeller yang sudah berisi resi.',
            'file.mimes' => 'File harus Excel (.xlsx/.xls) atau CSV dari ekspor BigSeller.',
        ]);

        try {
            $orders = $import->parse($request->file('file')->getRealPath());
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            return back()->with('error', 'File tidak bisa dibaca: ' . safe_error_message($e));
        }

        $filled = [];
        foreach ($orders as $data) {
            if (!empty($data['resi_fill']) && $this->fillResi($data, $request)) {
                $filled[] = $data['order_number'];
            }
        }

        if (!$filled) {
            return back()->with('error', 'Tidak ada resi yang diisi. Pastikan file berisi kolom Nomor Resi untuk pesanan yang resinya masih kosong di WMS.');
        }

        return back()->with('success', count($filled) . ' resi diisi otomatis dari file (' . implode(', ', $filled) . ').');
    }

    /**
     * Simpan pemetaan SKU marketplace yang diisi di pratinjau, lalu periksa ulang pesanan tanpa upload ulang.
     */
    public function map(Request $request, BigSellerOrderImport $import)
    {
        abort_unless(in_array(auth()->user()->role, SkuAlias::MANAGER_ROLES, true), 403, 'Pemetaan SKU hanya untuk Owner, Supervisor, dan Admin Gudang.');

        $validated = $request->validate([
            'token' => ['required', 'string'],
            'map' => ['nullable', 'array'],
            'map.*.alias' => ['required', 'string', 'max:255'],
            'map.*.sku' => ['nullable', 'string', 'max:255'],
        ]);

        $cached = Cache::get($this->cacheKey($validated['token']));
        if (!$cached) {
            return redirect()->route('gudang.outbound.import')
                ->with('error', 'Pratinjau sudah kedaluwarsa. Upload ulang filenya.');
        }

        $saved = [];
        $errors = [];
        foreach ($validated['map'] ?? [] as ['alias' => $alias, 'sku' => $sku]) {
            if (blank($sku)) {
                continue;
            }
            // Pilihan dari daftar berbentuk "SKU — nama produk"; ambil kodenya saja
            $sku = trim(explode(' — ', $sku)[0]);
            if ($error = SkuAlias::map($alias, $sku, auth()->id())) {
                $errors[] = $error;
            } else {
                $saved[SkuAlias::normalize($alias)] = SkuAlias::normalize($sku);
            }
        }

        if ($saved) {
            AuditTrail::create([
                'user_id' => auth()->id(),
                'action' => 'CREATE',
                'module' => 'SKU_ALIAS',
                'new_values' => json_encode($saved),
                'ip_address' => $request->ip(),
            ]);
        }

        $orders = $import->check($cached['orders']);
        Cache::put($this->cacheKey($validated['token']), ['orders' => $orders, 'fileName' => $cached['fileName']], now()->addMinutes(self::CACHE_MINUTES));

        return $this->previewView($orders, $validated['token'], $cached['fileName'], [
            'success' => $saved ? count($saved) . ' SKU berhasil dipetakan. Pratinjau sudah diperbarui.' : null,
            'error' => $errors ? implode(' ', $errors) : null,
        ]);
    }

    /**
     * Kembali ke pratinjau yang sama (mis. setelah membuat SKU baru), diperiksa ulang tanpa upload ulang.
     */
    public function show(string $token, BigSellerOrderImport $import)
    {
        $cached = Cache::get($this->cacheKey($token));
        if (!$cached) {
            return redirect()->route('gudang.outbound.import')
                ->with('error', 'Pratinjau sudah kedaluwarsa. Upload ulang filenya.');
        }

        $orders = $import->check($cached['orders']);
        Cache::put($this->cacheKey($token), ['orders' => $orders, 'fileName' => $cached['fileName']], now()->addMinutes(self::CACHE_MINUTES));

        return $this->previewView($orders, $token, $cached['fileName'], [
            'success' => session('success'),
            'error' => session('error'),
        ]);
    }

    /** SKU yang belum ada di Master SKU dicatat supaya tampil di daftar SKU Terhambat */
    private function recordUnregistered(array $orders, string $fileName): void
    {
        collect($orders)
            ->flatMap(fn ($order) => collect($order['items'])->where('known', false)
                ->map(fn ($item) => $item + ['order' => $order['order_number']]))
            ->groupBy('sku')
            ->each(fn ($items, $sku) => UnregisteredSku::record(
                (string) $sku,
                $items->first()['name'] ?? null,
                'IMPORT_BIGSELLER',
                $fileName,
                $items->pluck('order')->unique()->count(),
            ));
    }

    private function previewView(array $orders, string $token, string $fileName, array $flash = [])
    {
        // SKU yang belum dikenal, dengan nama produknya dari file, untuk dipetakan di pratinjau
        $unknown = collect($orders)->pluck('items')->flatten(1)->where('known', false)
            ->unique('sku')->sortBy('sku')->values();
        $skuOptions = $unknown->isNotEmpty()
            ? MasterSku::where('status', 'AKTIF')->orderBy('sku')->get(['sku', 'product_name', 'size'])
            : collect();

        // Tebakan awal: SKU gudang yang sama jika tanda baca dan spasi diabaikan (JER GOTHIC_M = JER-GOTHIC-M)
        $plain = fn ($code) => preg_replace('/[^A-Z0-9]/', '', strtoupper($code));
        $byPlain = $skuOptions->groupBy(fn ($sku) => $plain($sku->sku))->filter(fn ($group) => $group->count() === 1);
        $unknown = $unknown->map(fn ($item) => $item + ['suggest' => $byPlain->get($plain($item['sku']))?->first()?->sku]);

        return view('warehouse.outbound.import-preview', [
            'orders' => $orders,
            'token' => $token,
            'fileName' => $fileName,
            'flash' => $flash,
            'unknown' => $unknown,
            'canMap' => in_array(auth()->user()->role, SkuAlias::MANAGER_ROLES, true),
            'canCreateSku' => in_array(auth()->user()->role, BlockedSkuController::CREATE_SKU_ROLES, true),
            'canChangeInProcess' => in_array(auth()->user()->role, OrderItemChange::ROLES, true),
            'skuOptions' => $skuOptions,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'confirm_now' => ['nullable', 'boolean'],
            'apply' => ['nullable', 'array'],
            'apply.*' => ['string'],
        ]);

        $orders = Cache::pull($this->cacheKey($validated['token']))['orders'] ?? null;
        if (!$orders) {
            return redirect()->route('gudang.outbound.import')
                ->with('error', 'Pratinjau sudah kedaluwarsa. Upload ulang filenya.');
        }

        $confirmNow = $request->boolean('confirm_now');
        $apply = array_map('strtoupper', $validated['apply'] ?? []);
        $created = [];
        $confirmed = 0;
        $skipped = 0;
        $changed = [];
        $cancelled = [];
        $failed = [];
        $toReturn = 0;
        $resiFilled = [];

        DB::transaction(function () use ($orders, $confirmNow, $apply, $request, &$created, &$confirmed, &$skipped, &$changed, &$cancelled, &$failed, &$toReturn, &$resiFilled) {
            foreach ($orders as $data) {
                // Resi yang baru keluar di BigSeller langsung diisi ke pesanan lama, tanpa perlu dicentang,
                // supaya petugas picking/packing tidak perlu scan atau ketik resi lagi
                if (!empty($data['resi_fill']) && $this->fillResi($data, $request)) {
                    $resiFilled[] = $data['order_number'];
                }
                if (($data['action'] ?? null) === 'resi') {
                    continue;
                }

                // Pesanan yang sudah ada: hanya diubah jika dicentang di pratinjau
                if (!empty($data['updatable'])) {
                    if (!in_array($data['order_number'], $apply, true)) {
                        $skipped++;
                        continue;
                    }
                    try {
                        DB::transaction(function () use ($data, $request, &$changed, &$cancelled, &$toReturn) {
                            $order = Order::lockForUpdate()->findOrFail($data['existing']['id']);
                            if ($data['action'] === 'cancel') {
                                $this->cancelExisting($order, $request);
                                $cancelled[] = $order->order_number;

                                return;
                            }

                            if (!$order->itemsEditable(auth()->user())) {
                                throw new \RuntimeException("Order {$order->order_number} sudah mulai di-picking; itemnya hanya bisa diganti oleh Owner, Supervisor, atau Admin Gudang.");
                            }
                            // Order bisa saja diubah orang lain setelah pratinjau dibuat
                            if (!OrderItemChange::same(OrderItemChange::current($order), $data['change']['from'])) {
                                throw new \RuntimeException("Order {$order->order_number} sudah berubah sejak pratinjau dibuat. Upload ulang filenya.");
                            }
                            $prices = collect($data['items'])->mapWithKeys(fn ($item) => [$item['sku'] => $item['price']])->all();
                            $summary = OrderItemChange::apply($order, $data['change']['to'], $prices, auth()->id(), $request->ip(), 'import ulang BigSeller');
                            if ($summary) {
                                $changed[] = $order->order_number;
                                $toReturn += collect($summary['to_return'])->sum('qty');
                            }
                        });
                    } catch (\RuntimeException $e) {
                        $failed[] = $e->getMessage();
                    }
                    continue;
                }

                // Cek ulang saat menyimpan: bisa saja sudah diimpor dari tab lain
                if (!$data['importable'] || Order::withTrashed()->where('order_number', $data['order_number'])->exists()) {
                    $skipped++;
                    continue;
                }

                $order = Order::create([
                    'order_number' => $data['order_number'],
                    'customer_name' => Str::limit($data['customer_name'], 250, ''),
                    'customer_phone' => $data['customer_phone'],
                    'shipping_address' => $data['shipping_address'],
                    'courier' => $data['courier'],
                    'tracking_number' => BigSellerOrderImport::normalizeResi($data['tracking_number']) ?: null,
                    'status' => 'PENDING',
                    'order_type' => ($data['order_type'] ?? null) === Order::TYPE_SAMPLE ? Order::TYPE_SAMPLE : Order::TYPE_CUSTOMER,
                    'notes' => $this->notes($data),
                    'ship_by' => $this->shipBy($data),
                    'created_by' => auth()->id(),
                ]);

                foreach ($data['items'] as $item) {
                    OrderItem::create([
                        'order_id' => $order->id,
                        'sku' => $item['sku'],
                        'qty_ordered' => $item['qty'],
                        'qty_picked' => 0,
                        'qty_packed' => 0,
                        'price' => $item['price'],
                    ]);
                }

                // Langsung dikonfirmasi hanya jika stoknya cukup; sisanya tetap Pending di Outbound
                if ($confirmNow && !StockAvailability::shortages($order)) {
                    $order->update(['status' => 'CONFIRMED']);
                    $confirmed++;
                }

                $created[] = $order->order_number;
            }

            AuditTrail::create([
                'user_id' => auth()->id(),
                'action' => 'IMPORT',
                'module' => 'OUTBOUND',
                'new_values' => json_encode(array_filter([
                    'source' => 'BigSeller',
                    'confirmed' => $confirmed,
                    'orders' => $created,
                    'changed' => $changed,
                    'cancelled' => $cancelled,
                    'resi_filled' => $resiFilled,
                ], fn ($value) => $value !== [])),
                'ip_address' => $request->ip(),
            ]);
        });

        $parts = [];
        if ($created || (!$changed && !$cancelled && !$resiFilled)) {
            $message = count($created) . ' pesanan berhasil diimpor';
            if ($confirmNow && $created && $confirmed === count($created)) {
                $message .= ' dan langsung masuk daftar picking.';
            } elseif ($confirmNow && $created && $confirmed === 0) {
                $message .= ', tetapi semuanya tetap Pending karena stoknya kurang.';
            } elseif ($confirmNow && $created) {
                $pending = count($created) - $confirmed;
                $message .= ". {$confirmed} langsung masuk daftar picking, {$pending} tetap Pending karena stoknya kurang.";
            } else {
                $message .= '.';
            }
            $parts[] = $message;
        }
        if ($changed) {
            $parts[] = count($changed) . ' pesanan diganti itemnya (' . implode(', ', $changed) . ').';
        }
        if ($cancelled) {
            $parts[] = count($cancelled) . ' pesanan dibatalkan (' . implode(', ', $cancelled) . ').';
        }
        if ($resiFilled) {
            $parts[] = count($resiFilled) . ' resi diisi otomatis (' . implode(', ', $resiFilled) . ').';
        }
        if ($toReturn) {
            $parts[] = "{$toReturn} pcs barang lama perlu dikeluarkan dari keranjang/paket dan dikembalikan lewat menu Kembalikan ke Rak.";
        }
        if ($skipped) {
            $parts[] = "{$skipped} pesanan dilewati.";
        }

        $redirect = redirect()->route('gudang.outbound');
        if ($created || $changed || $cancelled || $resiFilled) {
            $redirect = $redirect->with('success', implode(' ', $parts));
            if ($failed) {
                $redirect = $redirect->with('error', 'Gagal: ' . implode(' ', $failed));
            }
        } else {
            $redirect = $redirect->with('error', implode(' ', array_merge($parts, $failed)));
        }

        return $redirect;
    }

    /**
     * Isi resi pesanan lama dari file. Diperiksa ulang saat menyimpan karena resi bisa saja
     * sudah diisi di meja packing setelah pratinjau dibuat.
     */
    private function fillResi(array $data, Request $request): bool
    {
        $resi = $data['resi_fill'];

        return DB::transaction(function () use ($data, $resi, $request) {
            $order = Order::lockForUpdate()->find($data['existing']['id']);
            if (!$order || filled($order->tracking_number) || in_array($order->status, [...Order::SENT_STATUSES, 'CANCELLED'], true)) {
                return false;
            }
            $usedElsewhere = Order::where('id', '!=', $order->id)
                ->where('status', '!=', 'CANCELLED')
                ->whereRaw('UPPER(tracking_number) = ?', [$resi])
                ->exists();
            if ($usedElsewhere) {
                return false;
            }

            $order->update(['tracking_number' => $resi]);
            PackingSession::where('order_id', $order->id)->where('status', '!=', 'CANCELLED')
                ->where(fn ($q) => $q->whereNull('tracking_number')->orWhere('tracking_number', ''))
                ->update(['tracking_number' => $resi]);

            AuditTrail::create([
                'user_id' => auth()->id(),
                'action' => 'SET_RESI',
                'module' => 'OUTBOUND',
                'new_values' => json_encode(['order_number' => $order->order_number, 'tracking_number' => $resi, 'source' => 'import ulang BigSeller']),
                'ip_address' => $request->ip(),
            ]);

            return true;
        });
    }

    /**
     * Pesanan yang dibatalkan di marketplace ikut dibatalkan di WMS. Order yang sedang diproses
     * memakai alur pembatalan biasa (barang yang sudah diambil masuk daftar Kembalikan ke Rak).
     */
    private function cancelExisting(Order $order, Request $request): void
    {
        $reason = 'Dibatalkan di marketplace (import ulang BigSeller)';
        if (in_array($order->status, Order::IN_PROCESS_STATUSES, true)) {
            if (!in_array(auth()->user()->role, OrderCancellation::ROLES, true)) {
                throw new \RuntimeException("Order {$order->order_number} sedang diproses; hanya Owner, Supervisor, atau Admin Gudang yang bisa membatalkannya.");
            }
            OrderCancellation::cancel($order, $reason, auth()->id(), $request->ip());

            return;
        }
        if (!in_array($order->status, ['PENDING', 'CONFIRMED'], true)) {
            throw new \RuntimeException("Order {$order->order_number} ({$order->status_label}) tidak bisa dibatalkan.");
        }

        $oldStatus = $order->status;
        $order->update(['status' => 'CANCELLED']);
        AuditTrail::create([
            'user_id' => auth()->id(),
            'action' => 'UPDATE_STATUS',
            'module' => 'OUTBOUND',
            'old_values' => json_encode(['status' => $oldStatus]),
            'new_values' => json_encode(['status' => 'CANCELLED', 'order_number' => $order->order_number, 'reason' => $reason]),
            'ip_address' => $request->ip(),
        ]);
    }

    /** Batas kirim dari file (lihat BigSellerOrderImport::deadline); null = dihitung dari waktu import */
    private function shipBy(array $data): ?Carbon
    {
        $deadline = array_key_exists('deadline', $data) ? $data['deadline'] : BigSellerOrderImport::deadline($data)[0];

        return $deadline ? Carbon::parse($deadline, config('app.timezone')) : null;
    }

    private function notes(array $data): string
    {
        return collect([
            'Import BigSeller' . ($data['marketplace'] ? " ({$data['marketplace']})" : ''),
            !empty($data['sample_reason']) ? "Sample affiliate ({$data['sample_reason']})" : null,
            $data['buyer'] ? "Pembeli: {$data['buyer']}" : null,
            $data['ordered_at'] ? "Dipesan: {$data['ordered_at']}" : null,
            !empty($data['paid_at']) && $data['paid_at'] !== $data['ordered_at'] ? "Dibayar: {$data['paid_at']}" : null,
            $data['buyer_message'] ? "Pesan pembeli: {$data['buyer_message']}" : null,
            $data['seller_note'] ? "Catatan penjual: {$data['seller_note']}" : null,
        ])->filter()->implode("\n");
    }

    private function cacheKey(string $token): string
    {
        return 'bigseller-import:' . auth()->id() . ':' . $token;
    }
}
