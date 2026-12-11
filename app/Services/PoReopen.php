<?php

namespace App\Services;

use App\Models\AuditTrail;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderReceipt;
use App\Models\StockMovement;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Buka kembali PO yang terlanjur Sudah Diterima karena info dari bagian penerimaan salah, padahal
 * barangnya belum lengkap. Per item bisa dibetulkan:
 * - qty yang benar-benar datang (hanya bisa dikurangi): kelebihannya dibalik dari penerimaan terakhir
 *   dulu, jadi stok di rak, baris inbound, dan riwayat penerimaan PO ikut turun;
 * - qty dipesan: kalau PO sempat dikecilkan supaya "selesai" padahal sisanya masih akan dikirim.
 * Hasilnya PO kembali Diterima Sebagian (atau status sebelum barang datang jika qty diterima jadi 0),
 * sehingga sisanya bisa diterima lagi lewat Inbound. Semua perubahan dan alasannya dicatat di catatan
 * PO dan audit trail. Dipanggil di dalam transaksi DB.
 */
class PoReopen
{
    /**
     * @param  array<string, int>  $received  sku => qty yang benar-benar diterima (tidak boleh lebih dari sekarang)
     * @param  array<string, int>  $ordered  sku => qty dipesan yang benar
     * @return array{status: string, changes: array<int, string>, receipts: array<int, string>, returned: Collection<int, \App\Models\Order>}
     */
    public static function reopen(string $poId, array $received, array $ordered, string $reason, bool $returnOrders, string $userId, string $userName, ?string $ip): array
    {
        $po = PurchaseOrder::with('items')->lockForUpdate()->findOrFail($poId);
        if ($po->status !== 'RECEIVED') {
            throw ValidationException::withMessages(['po' => "PO {$po->po_number} berstatus {$po->status_label}, bukan Sudah Diterima, jadi tidak perlu dibuka kembali."]);
        }

        // 1. Angka baru per item
        $plan = [];
        $problems = [];
        foreach ($po->items as $item) {
            $newReceived = (int) ($received[$item->sku] ?? $item->qty_received);
            $newOrdered = (int) ($ordered[$item->sku] ?? $item->qty_ordered);
            if ($newReceived < 0 || $newReceived > $item->qty_received) {
                $problems[] = "{$item->sku}: qty diterima hanya bisa dikurangi (sekarang {$item->qty_received} pcs). Barang yang datang lagi diterima lewat Inbound setelah PO dibuka kembali.";
            }
            if ($newOrdered < max(1, $newReceived)) {
                $problems[] = "{$item->sku}: qty dipesan ({$newOrdered}) tidak boleh kurang dari qty diterima ({$newReceived}) atau nol.";
            }
            $plan[$item->sku] = ['item' => $item, 'received' => $newReceived, 'ordered' => $newOrdered];
        }
        if ($problems) {
            throw ValidationException::withMessages(['items' => $problems]);
        }
        if (collect($plan)->every(fn ($p) => $p['received'] >= $p['ordered'])) {
            throw ValidationException::withMessages(['items' => 'Semua item masih lengkap. Kurangi qty diterima yang ternyata belum datang, atau naikkan qty dipesan untuk sisa yang masih ditunggu.']);
        }

        // 2. Kelebihan qty diterima dibalik dari penerimaan terakhir dulu
        $lines = collect();
        $changes = collect();
        $receiptsByLine = collect();
        foreach ($plan as $sku => $p) {
            $excess = $p['item']->qty_received - $p['received'];
            if ($excess === 0) {
                continue;
            }
            $receipts = PurchaseOrderReceipt::where('purchase_order_item_id', $p['item']->id)
                ->whereNotNull('stock_movement_id')
                ->orderByDesc('received_date')
                ->orderByDesc('stock_movement_id')
                ->lockForUpdate()
                ->get();
            $movements = StockMovement::whereIn('id', $receipts->pluck('stock_movement_id'))->where('type', 'INBOUND')->lockForUpdate()->get()->keyBy('id');

            foreach ($receipts as $receipt) {
                $line = $movements[$receipt->stock_movement_id] ?? null;
                if ($excess === 0 || !$line) {
                    continue;
                }
                $take = min($excess, $line->qty);
                $lines->push($line);
                $changes[$line->id] = -$take;
                $receiptsByLine[$line->id] = $receipt;
                $excess -= $take;
            }

            if ($excess > 0) {
                $problems[] = "{$sku}: {$excess} pcs dari qty diterima tidak punya riwayat penerimaan (dicatat sebelum fitur riwayat ada), jadi stoknya tidak bisa dibalik otomatis. Kurangi lewat stock opname, lalu buka kembali PO dengan qty dipesan yang benar.";
            }
        }
        if ($problems) {
            throw ValidationException::withMessages(['items' => $problems]);
        }

        // 3. Stok yang mau dikurangi harus masih ada; order yang belum diambil boleh dikembalikan ke Menunggu Stok
        $returned = $returnOrders && $lines->isNotEmpty()
            ? InboundCorrection::returnOrders($lines, $changes, $userId, $ip, $reason)
            : collect();
        InboundCorrection::checkDecrease($lines, $changes);

        $before = self::snapshot($po);

        // 4. Balik stok, baris inbound, dan riwayat penerimaan
        $touchedReceipts = [];
        foreach ($lines as $line) {
            $delta = $changes[$line->id];
            $receipt = $receiptsByLine[$line->id];
            $touchedReceipts[] = $line->reference_no;

            InboundCorrection::moveStock($line->sku, $line->bin_code, $delta);
            $newQty = $line->qty + $delta;
            if ($newQty === 0) {
                $receipt->delete();
                $line->delete();
                continue;
            }
            $line->update(['qty' => $newQty, 'qty_after' => $line->qty_before + $newQty]);
            $receipt->update(['qty' => $newQty]);
        }

        // 5. Qty di PO
        $summary = [];
        foreach ($plan as $sku => $p) {
            $item = $p['item'];
            $parts = [];
            if ($p['received'] !== $item->qty_received) {
                $parts[] = "diterima {$item->qty_received} → {$p['received']}";
            }
            if ($p['ordered'] !== $item->qty_ordered) {
                $parts[] = "dipesan {$item->qty_ordered} → {$p['ordered']}";
            }
            if ($parts) {
                $item->update(['qty_received' => $p['received'], 'qty_ordered' => $p['ordered']]);
                $summary[] = $sku . ' ' . implode(', ', $parts);
            }
        }

        $status = InboundCorrection::refreshPoStatus($po);
        $po->refresh()->load('items');

        $po->update(['notes' => trim('Dibuka kembali oleh ' . $userName . ' (' . now()->format('d/m/Y H:i') . '): '
            . implode('; ', $summary) . '. Alasan: ' . $reason . "\n" . $po->notes)]);

        $touchedReceipts = array_values(array_unique($touchedReceipts));
        AuditTrail::create([
            'user_id' => $userId,
            'action' => 'REOPEN_PO',
            'module' => 'PURCHASE_ORDER',
            'old_values' => json_encode($before, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'new_values' => json_encode(self::snapshot($po) + [
                'po_id' => $po->id,
                'reason' => $reason,
                'changes' => $summary,
            ] + ($touchedReceipts ? ['receipts' => $touchedReceipts] : [])
              + ($returned->isNotEmpty() ? ['returned_orders' => $returned->pluck('order_number')->all()] : []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'ip_address' => $ip,
        ]);

        return ['status' => $status, 'changes' => $summary, 'receipts' => $touchedReceipts, 'returned' => $returned];
    }

    private static function snapshot(PurchaseOrder $po): array
    {
        return [
            'po_number' => $po->po_number,
            'status' => $po->status,
            'items' => $po->items->map(fn ($i) => "{$i->sku} diterima {$i->qty_received}/{$i->qty_ordered}")->values()->all(),
        ];
    }
}
