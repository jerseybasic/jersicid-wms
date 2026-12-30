<?php

namespace App\Services;

use App\Models\AuditTrail;
use App\Models\CourierHandoverItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\StockActive;
use App\Models\StockMovement;

class OrderCancellation
{
    public const ROLES = ['OWNER', 'SUPERVISOR', 'ADMIN_GUDANG'];

    public static function cancel(Order $order, ?string $reason, string $userId, ?string $ip): void
    {
        if (!in_array($order->status, Order::IN_PROCESS_STATUSES, true)) {
            throw new \RuntimeException("Order {$order->order_number} ({$order->status_label}) tidak bisa dibatalkan dari sini.");
        }

        $oldStatus = $order->status;

        $picking = $order->pickingSession()->lockForUpdate()->first();
        if ($picking && $picking->status !== 'COMPLETED') {
            $picking->update(['status' => 'CANCELLED']);
            if ($picking->batch) {
                Picking::refreshBatch($picking->batch);
            }
        }
        $packing = $order->packingSession()->whereNotIn('status', ['COMPLETED', 'CANCELLED'])->first();
        if ($packing) {
            $packing->update(['status' => 'CANCELLED']);
            Packing::refreshBatch($packing->batch);
        }

        CourierHandoverItem::where('order_id', $order->id)
            ->whereHas('handover', fn($q) => $q->where('status', 'OPEN'))
            ->delete();

        $order->update(['status' => 'CANCELLED']);

        AuditTrail::create([
            'user_id' => $userId,
            'action' => 'UPDATE_STATUS',
            'module' => 'OUTBOUND',
            'old_values' => json_encode(['status' => $oldStatus]),
            'new_values' => json_encode(array_filter([
                'status' => 'CANCELLED',
                'order_number' => $order->order_number,
                'reason' => $reason,
                'to_return' => (int) $order->items()->sum('qty_picked'),
            ])),
            'ip_address' => $ip,
        ]);
    }

    public static function reactivate(Order $order, string $userId, ?string $ip): void
    {
        if ($order->status !== 'CANCELLED') {
            throw new \RuntimeException("Order {$order->order_number} ({$order->status_label}) tidak sedang dibatalkan.");
        }
        $toReturn = (int) $order->items()->sum('qty_picked');
        if ($toReturn > 0) {
            throw new \RuntimeException("Order {$order->order_number}: {$toReturn} pcs barangnya belum dikembalikan ke rak. Kembalikan dulu lewat Kembalikan ke Rak, lalu aktifkan lagi.");
        }

        if ($packing = $order->packingSession) {
            $packingBatch = $packing->batch;
            $packing->items()->delete();
            $packing->delete();
            Packing::refreshBatch($packingBatch);
        }
        if ($picking = $order->pickingSession) {
            $batch = $picking->batch;
            $picking->items()->delete();
            $picking->delete();
            if ($batch) {
                Picking::refreshBatch($batch);
            }
        }
        $order->items()->update(['qty_picked' => 0, 'qty_packed' => 0, 'bin_code' => null]);
        $order->update(['status' => 'PENDING', 'waiting_stock_at' => null, 'picked_at' => null, 'packed_at' => null, 'picked_by' => null, 'packed_by' => null, 'shipped_at' => null]);

        AuditTrail::create([
            'user_id' => $userId,
            'action' => 'REACTIVATE',
            'module' => 'OUTBOUND',
            'old_values' => json_encode(['status' => 'CANCELLED']),
            'new_values' => json_encode(['status' => 'PENDING', 'order_number' => $order->order_number]),
            'ip_address' => $ip,
        ]);
    }

    public static function pendingItems()
    {
        return OrderItem::where('qty_picked', '>', 0)
            ->whereHas('order', fn($q) => $q->where('status', 'CANCELLED'));
    }

    public static function putBack(OrderItem $item, string $bin, int $qty, string $userId, ?string $ip): void
    {
        $bin = strtoupper(trim($bin));
        if ($qty < 1 || $qty > $item->qty_picked) {
            throw new \RuntimeException("{$item->sku}: sisa yang perlu dikembalikan {$item->qty_picked} pcs.");
        }
        if ($bin === '') {
            throw new \RuntimeException('Pilih rak tujuan dulu.');
        }

        $order = $item->order;
        self::returnToBin($item->sku, $bin, $qty, $order?->order_number, 'ORDER_CANCEL', "Order batal {$order?->order_number}, barang dikembalikan ke rak", $userId, $ip);

        $left = $item->qty_picked - $qty;
        $item->update(['qty_picked' => $left, 'qty_packed' => min((int) $item->qty_packed, $left)]);
    }

    public static function returnToBin(string $sku, string $bin, int $qty, ?string $referenceNo, string $referenceType, string $notes, string $userId, ?string $ip): void
    {
        $stock = StockActive::where('sku', $sku)->where('bin_code', $bin)->lockForUpdate()->first()
            ?? StockActive::create(['sku' => $sku, 'bin_code' => $bin, 'qty' => 0, 'reserved_qty' => 0]);
        $before = $stock->qty;
        $stock->update(['qty' => $before + $qty, 'last_movement_at' => now()]);

        StockMovement::create([
            'user_id' => $userId,
            'sku' => $sku,
            'bin_code' => $bin,
            'type' => 'RETURN',
            'qty' => $qty,
            'qty_before' => $before,
            'qty_after' => $before + $qty,
            'reference_no' => $referenceNo,
            'reference_type' => $referenceType,
            'notes' => $notes,
            'ip_address' => $ip,
        ]);
    }
}
