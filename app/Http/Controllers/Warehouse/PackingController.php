<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PackingBatch;
use App\Models\PackingSession;
use App\Models\PackingSessionItem;
use App\Models\PickingSession;
use App\Models\AuditTrail;
use App\Services\Packing;
use App\Services\Picking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PackingController extends Controller
{
    /** Jenis masalah yang bisa dilaporkan saat packing */
    public const PROBLEMS = [
        'RUSAK' => 'Rusak / cacat',
        'SALAH' => 'Salah barang / ukuran',
        'KURANG' => 'Tidak ada di keranjang',
        'HABIS' => 'Stok fisik habis, tunda order',
    ];

    public function index(Request $request)
    {
        $query = PackingSession::with(['order', 'user:id,name'])
            ->orderBy('created_at', 'desc');

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $query->where('session_number', 'like', "%{$request->search}%");
        }

        $sessions = $query->paginate(20);

        $counts = PackingSession::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $stats = [
            'pending' => (int) ($counts['PENDING'] ?? 0),
            'in_progress' => (int) ($counts['IN_PROGRESS'] ?? 0),
            'completed' => (int) ($counts['COMPLETED'] ?? 0),
        ];

        return view('warehouse.packing.index', compact('sessions', 'stats'));
    }

    public function create()
    {
        // Order yang picking-nya sudah selesai (status PACKING) dan belum punya sesi packing
        $availableOrders = Order::where('status', 'PACKING')
            ->whereDoesntHave('packingSession')
            ->with(['items', 'pickingSession'])
            ->orderBy('created_at', 'asc')
            ->get();

        return view('warehouse.packing.create', compact('availableOrders'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'order_id' => ['required', 'exists:orders,id'],
            'courier' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
            'start_now' => ['nullable', 'boolean'],
        ]);

        try {
            $session = DB::transaction(function () use ($validated, $request) {
                $user = auth()->user();
                $order = Order::with('pickingSession.items')->lockForUpdate()->findOrFail($validated['order_id']);
                $session = Packing::createForOrder($order, $user->id, [
                    'courier' => $validated['courier'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                ]);

                AuditTrail::create([
                    'user_id' => $user->id,
                    'action' => 'CREATE',
                    'module' => 'PACKING',
                    'new_values' => json_encode([
                        'session_number' => $session->session_number,
                        'order_id' => $order->id,
                    ]),
                    'ip_address' => $request->ip(),
                ]);

                return $session;
            });

            return redirect()->route('gudang.packing.show', $session->id)
                ->with('success', 'Mulai packing. Scan atau ketuk setiap barang yang dimasukkan ke paket.');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal membuat packing session: ' . safe_error_message($e));
        }
    }

    public function show($id)
    {
        $session = PackingSession::with(['order', 'items.masterSku', 'user:id,name', 'pickingSession.items'])
            ->findOrFail($id);

        return view('warehouse.packing.show', compact('session'));
    }

    public function start($id)
    {
        $session = PackingSession::findOrFail($id);
        $user = auth()->user();

        if ($session->status !== 'PENDING') {
            return back()->with('error', 'Hanya session PENDING yang bisa dimulai.');
        }

        $session->update([
            'status' => 'IN_PROGRESS',
            'started_at' => now(),
        ]);

        AuditTrail::create([
            'user_id' => $user->id,
            'action' => 'START',
            'module' => 'PACKING',
            'new_values' => json_encode(['session_number' => $session->session_number]),
            'ip_address' => request()->ip(),
        ]);

        return back()->with('success', 'Sesi packing dimulai.');
    }

    public function packItem(Request $request, $sessionId, $itemId)
    {
        // Jumlah manual melewati scan: hanya untuk role pengawas, dan alasannya dicatat
        abort_unless(in_array(auth()->user()->role, Picking::MANUAL_ROLES, true), 403, 'Input jumlah manual hanya untuk Owner, Supervisor, dan Admin Gudang.');

        $validated = $request->validate([
            'qty_packed' => ['required', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'max:200'],
        ], ['reason.required' => 'Tulis alasan input manual (tercatat di riwayat).']);

        try {
            DB::transaction(function () use ($sessionId, $itemId, $validated, $request) {
                $session = PackingSession::with('order')->lockForUpdate()->findOrFail($sessionId);
                $item = $session->items()->lockForUpdate()->findOrFail($itemId);
                $before = $item->qty_packed;

                $this->applyPack($session, $item, (int) $validated['qty_packed']);

                AuditTrail::create([
                    'user_id' => auth()->id(),
                    'action' => 'MANUAL_QTY',
                    'module' => 'PACKING',
                    'old_values' => json_encode(['qty_packed' => $before]),
                    'new_values' => json_encode(['session_number' => $session->session_number, 'sku' => $item->sku, 'qty_packed' => (int) $validated['qty_packed'], 'reason' => $validated['reason']]),
                    'ip_address' => $request->ip(),
                ]);
            });

            return back()->with('success', 'Item dikemas.');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal packing item: ' . safe_error_message($e));
        }
    }

    /**
     * Scan di layar packing: setiap scan SKU menambah 1 qty dikemas.
     * SKU yang bukan bagian order ditolak supaya barang salah tidak ikut terkirim.
     */
    public function scan(Request $request, $id)
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:100'],
        ]);

        $code = strtoupper(trim($validated['code']));

        try {
            $result = DB::transaction(function () use ($id, $code) {
                $session = PackingSession::lockForUpdate()->findOrFail($id);

                if ($session->status !== 'IN_PROGRESS') {
                    throw new \RuntimeException($session->status === 'CANCELLED' ? Picking::CANCELLED_MESSAGE : 'Mulai sesi packing dulu sebelum scan.');
                }

                $item = $session->items()
                    ->where('sku', $code)
                    ->whereColumn('qty_packed', '<', 'qty_ordered')
                    ->lockForUpdate()
                    ->first();

                if (!$item) {
                    if (!$session->items()->where('sku', $code)->exists() && ($order = Order::findByCode($code))) {
                        throw new \RuntimeException($order->id === $session->order_id
                            ? "Ini label order {$order->order_number} yang sedang dikemas. Sekarang scan barangnya."
                            : "Ini label order lain ({$order->order_number}). Selesaikan packing {$session->order?->order_number} dulu.");
                    }
                    throw new \RuntimeException($session->items()->where('sku', $code)->exists()
                        ? "SKU {$code} sudah lengkap dikemas. Jangan dimasukkan lagi."
                        : "{$code} bukan bagian dari order ini. Jangan dikemas.");
                }

                return $this->packOne($session, $item);
            });

            return response()->json($result);
        } catch (\Exception $e) {
            return response()->json(['ok' => false, 'message' => safe_error_message($e)], 422);
        }
    }

    /**
     * Set total qty dikemas untuk satu item. Dipanggil di dalam transaksi.
     */
    private function applyPack(PackingSession $session, PackingSessionItem $item, int $qtyPacked): void
    {
        Packing::apply($session, $item, $qtyPacked, auth()->id());
    }

    /**
     * Ketuk barang di daftar: +1 sama dengan scan barangnya (untuk barang yang belum ada
     * barcode-nya), -1 mengoreksi barang yang salah dimasukkan.
     */
    public function tap(Request $request, $sessionId, $itemId)
    {
        $validated = $request->validate(['delta' => ['required', 'integer', 'in:1,-1']]);

        try {
            $result = DB::transaction(function () use ($sessionId, $itemId, $validated, $request) {
                $session = PackingSession::lockForUpdate()->findOrFail($sessionId);
                $item = $session->items()->lockForUpdate()->findOrFail($itemId);

                if ($session->status !== 'IN_PROGRESS') {
                    throw new \RuntimeException($session->status === 'CANCELLED' ? Picking::CANCELLED_MESSAGE : 'Packing ini sudah selesai.');
                }

                if ((int) $validated['delta'] === -1) {
                    if ($item->qty_packed < 1) {
                        throw new \RuntimeException("{$item->sku} belum ada yang dikemas.");
                    }
                    $this->applyPack($session, $item, $item->qty_packed - 1);
                    $item->refresh();

                    AuditTrail::create([
                        'user_id' => auth()->id(),
                        'action' => 'PACK_UNDO',
                        'module' => 'PACKING',
                        'new_values' => json_encode(['session_number' => $session->session_number, 'sku' => $item->sku]),
                        'ip_address' => $request->ip(),
                    ]);

                    return [
                        'ok' => true,
                        'type' => 'undo',
                        'message' => "Keluarkan 1 pcs {$item->sku} dari paket: {$item->qty_packed}/{$item->qty_ordered}",
                        'items' => [['id' => $item->id, 'qty' => $item->qty_packed, 'status' => $item->status]],
                    ];
                }

                if ($item->qty_packed >= $item->qty_ordered) {
                    throw new \RuntimeException("{$item->sku} sudah lengkap dikemas.");
                }

                AuditTrail::create([
                    'user_id' => auth()->id(),
                    'action' => 'MANUAL_PACK',
                    'module' => 'PACKING',
                    'new_values' => json_encode(['session_number' => $session->session_number, 'sku' => $item->sku]),
                    'ip_address' => $request->ip(),
                ]);

                return $this->packOne($session, $item);
            });

            return response()->json($result);
        } catch (\Exception $e) {
            return response()->json(['ok' => false, 'message' => safe_error_message($e)], 422);
        }
    }

    /** Kemas 1 pcs item lalu jawaban untuk kotak scan */
    private function packOne(PackingSession $session, PackingSessionItem $item): array
    {
        $this->applyPack($session, $item, $item->qty_packed + 1);

        $item->refresh();
        $session->refresh();

        return [
            'ok' => true,
            'type' => 'sku',
            'message' => "{$item->sku}: {$item->qty_packed}/{$item->qty_ordered}",
            'items' => [['id' => $item->id, 'qty' => $item->qty_packed, 'status' => $item->status]],
            'completed' => $session->status === 'COMPLETED',
        ];
    }

    /**
     * "Ada masalah" pada satu barang saat packing: rusak, salah barang/ukuran, atau kurang di keranjang.
     * 1 pcs dikeluarkan, order kembali ke picking untuk mengambil penggantinya, dan packing
     * dilanjutkan setelah pengganti diambil.
     *
     * HABIS: barangnya kurang dan di rak juga tidak ada, padahal stok di sistem masih ada. Dicatat sebagai
     * "barang tidak ada di rak" (stok rak ditahan sampai dicek supervisor). Jika rak lain masih punya stok,
     * penggantinya diambil dari sana; jika tidak, order ditunda (Menunggu stok) dan keluar dari packing,
     * jadi keranjang lain di packing gabungan tetap bisa selesai dan dikirim.
     */
    public function problem(Request $request, $sessionId, $itemId)
    {
        $validated = $request->validate(['reason' => ['required', 'in:' . implode(',', array_keys(self::PROBLEMS))]]);
        $reason = $validated['reason'];

        try {
            [$session, $pickItem, $missing] = DB::transaction(function () use ($sessionId, $itemId, $reason, $request) {
                $session = PackingSession::with('order')->lockForUpdate()->findOrFail($sessionId);
                $item = $session->items()->lockForUpdate()->findOrFail($itemId);

                if ($session->status !== 'IN_PROGRESS') {
                    throw new \RuntimeException($session->status === 'CANCELLED' ? Picking::CANCELLED_MESSAGE : 'Packing ini sudah selesai.');
                }
                if ($session->order?->status !== 'PACKING') {
                    throw new \RuntimeException('Order ini sedang menunggu barang pengganti diambil.');
                }

                $picking = PickingSession::with('order', 'batch')->lockForUpdate()->findOrFail($session->picking_session_id);
                // Item bisa diambil dari beberapa rak: keluarkan dari baris rak yang terakhir diambil
                $pickItem = $picking->items()->where('order_item_id', $item->order_item_id)->where('qty_picked', '>', 0)
                    ->orderByDesc('updated_at')->lockForUpdate()->first();
                if (!$pickItem) {
                    throw new \RuntimeException("{$item->sku} belum ada yang diambil.");
                }

                // Stok habis = barangnya memang tidak ada (tidak ikut dikemas), jadi diperlakukan seperti kurang di keranjang
                Picking::replaceOne($picking, $pickItem, $reason === 'HABIS' ? 'KURANG' : $reason, auth()->id(), $request->ip());

                // Barang yang dikeluarkan tidak lagi dihitung sebagai sudah dikemas
                $picked = (int) $picking->items()->where('order_item_id', $item->order_item_id)->sum('qty_picked');
                if ($item->qty_packed > $picked) {
                    $item->update(['qty_packed' => $picked, 'status' => $picked > 0 ? 'PARTIAL' : 'PENDING']);
                }

                AuditTrail::create([
                    'user_id' => auth()->id(),
                    'action' => 'PACK_PROBLEM',
                    'module' => 'PACKING',
                    'new_values' => json_encode(['session_number' => $session->session_number, 'sku' => $item->sku, 'reason' => $reason]),
                    'ip_address' => $request->ip(),
                ]);

                $missing = $reason === 'HABIS'
                    ? Picking::reportMissing($picking, $pickItem->fresh(), auth()->id(), $request->ip())
                    : null;

                return [$session, $pickItem->fresh(), $missing];
            });
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        // Dari packing gabungan: tetap di layar gabungan supaya keranjang lain langsung lanjut
        $batchId = $request->boolean('from_batch') && PackingBatch::whereKey($session->packing_batch_id)->exists() ? $session->packing_batch_id : null;
        $backTo = $batchId
            ? redirect()->route('gudang.packing-batch.show', $batchId)
            : redirect()->route('gudang.packing.show', $session->id);

        if ($missing) {
            [$message, $newBin] = $missing;
            if (!$newBin) {
                // Order ditunda dan sesi packingnya sudah dihapus
                return ($batchId ? $backTo : redirect()->route('gudang.tugas'))->with('success', $message);
            }

            return $backTo->with('success', "{$message} Setelah penggantinya diambil, lanjutkan packing.");
        }

        $aside = ['RUSAK' => 'Sisihkan barang yang rusak. ', 'SALAH' => 'Kembalikan barang yang salah ke raknya. ', 'KURANG' => ''][$reason];

        return $backTo->with('success', "{$aside}Ambil 1 pcs {$pickItem->sku} pengganti di rak {$pickItem->bin_code}, lalu lanjutkan packing.");
    }

    /**
     * Isi nomor resi dari layar packing (scan label BigSeller atau ketik).
     * Resi kosong boleh diisi semua staf; mengganti resi yang sudah ada hanya untuk pengawas.
     */
    public function resi(Request $request, $id)
    {
        $validated = $request->validate([
            'tracking_number' => ['required', 'string', 'max:100'],
        ], ['tracking_number.required' => 'Scan atau ketik nomor resinya.']);

        $resi = strtoupper(preg_replace('/\s+/', '', $validated['tracking_number']));

        try {
            $order = DB::transaction(function () use ($id, $resi, $request) {
                $session = PackingSession::lockForUpdate()->findOrFail($id);
                $order = Order::lockForUpdate()->findOrFail($session->order_id);

                if (in_array($order->status, [...Order::SENT_STATUSES, 'CANCELLED'], true)) {
                    throw new \RuntimeException("Order {$order->order_number} sudah {$order->status_label}, resinya tidak bisa diubah di sini.");
                }
                // Form dibuka saat resi masih kosong, tapi sementara itu sudah diisi orang lain: jangan ditimpa
                if (filled($order->tracking_number) && $request->boolean('expect_empty')) {
                    throw new \RuntimeException("Resi order {$order->order_number} sudah terisi {$order->tracking_number}. Muat ulang halaman; minta Admin Gudang atau Supervisor kalau resinya perlu diganti.");
                }
                if (filled($order->tracking_number) && !in_array(auth()->user()->role, Picking::MANUAL_ROLES, true)) {
                    throw new \RuntimeException('Resi sudah terisi. Minta Admin Gudang atau Supervisor kalau resinya perlu diganti.');
                }
                // Resi yang sama di order lain = label tertukar
                $other = Order::where('id', '!=', $order->id)
                    ->where('status', '!=', 'CANCELLED')
                    ->whereRaw('UPPER(tracking_number) = ?', [$resi])
                    ->first();
                if ($other) {
                    throw new \RuntimeException("Resi {$resi} sudah dipakai order {$other->order_number}. Cek lagi labelnya, mungkin tertukar.");
                }
                if (Order::whereRaw('UPPER(order_number) = ?', [$resi])->exists()) {
                    throw new \RuntimeException("{$resi} adalah nomor order, bukan resi. Scan barcode resi di label kirim.");
                }

                $before = $order->tracking_number;
                $order->update(['tracking_number' => $resi]);
                $session->update(['tracking_number' => $resi]);

                AuditTrail::create([
                    'user_id' => auth()->id(),
                    'action' => $before ? 'CHANGE_RESI' : 'SET_RESI',
                    'module' => 'PACKING',
                    'old_values' => $before ? json_encode(['tracking_number' => $before]) : null,
                    'new_values' => json_encode(['order_number' => $order->order_number, 'tracking_number' => $resi]),
                    'ip_address' => $request->ip(),
                ]);

                return $order;
            });

            return back()->with('success', "Resi {$resi} tersimpan untuk order {$order->order_number}.");
        } catch (\Exception $e) {
            return back()->with('error', safe_error_message($e));
        }
    }

    public function destroy($id)
    {
        $session = PackingSession::findOrFail($id);
        $user = auth()->user();
        abort_unless($user->canCancelWorkOf($session->user_id), 403, 'Hanya pembuatnya, Admin Gudang, Supervisor, atau Owner yang bisa membatalkan pekerjaan ini.');

        if (in_array($session->status, ['COMPLETED', 'CANCELLED'], true)) {
            return back()->with('error', 'Tidak dapat menghapus session yang sudah selesai atau dibatalkan.');
        }

        DB::transaction(function () use ($session, $user) {
            $session->order?->items()->update(['qty_packed' => 0]);
            $session->items()->delete();
            $batch = $session->batch;
            $session->delete();
            Packing::refreshBatch($batch);

            AuditTrail::create([
                'user_id' => $user->id,
                'action' => 'DELETE',
                'module' => 'PACKING',
                'new_values' => json_encode(['session_number' => $session->session_number]),
                'ip_address' => request()->ip(),
            ]);
        });

        return back()->with('success', 'Sesi packing dihapus.');
    }
}
