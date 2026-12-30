<?php

namespace App\Services;

use App\Models\MasterSku;
use App\Models\Order;
use App\Models\SkuAlias;
use App\Models\StockActive;
use PhpOffice\PhpSpreadsheet\IOFactory;

class BigSellerOrderImport
{
    public const REQUIRED_COLUMNS = ['Nomor Pesanan', 'SKU', 'Jumlah'];
    public const DEADLINE_COLUMNS = ['Batas Waktu Pengiriman', 'Waktu Kirim Paling Lambat', 'Batas Kirim', 'Ship By Date'];
    public const PAID_COLUMNS = ['Waktu Pesanan Dibayar', 'Waktu Pembayaran'];
    public const TRACKING_COLUMNS = ['Nomor Resi', 'No. Resi', 'No Resi', 'Resi', 'Nomor Pelacakan', 'Tracking Number', 'No. AWB', 'AWB'];
    public const ORDER_TYPE_COLUMNS = ['Jenis Pesanan', 'Penandaan Pesanan', 'Tipe Pesanan', 'Order Type', 'Tag Pesanan', 'Label Pesanan'];
    public const SAMPLE_NOTE_COLUMNS = ['Catatan Penjual', 'Catatan untuk Customer Service', 'Catatan untuk Pengambilan Barang'];
    public const SAMPLE_PATTERN = '/sampel|sample|afiliasi|affiliasi|affiliate|afiliate|kreator|creator/i';

    public function parse(string $path): array
    {
        $rows = IOFactory::load($path)->getActiveSheet()->toArray(null, false, false, false);
        $header = array_map(fn($h) => trim((string) $h), array_shift($rows) ?? []);
        $missing = array_diff(self::REQUIRED_COLUMNS, $header);
        if ($missing) {
            throw new \InvalidArgumentException('Kolom ' . implode(', ', $missing) . ' tidak ditemukan. Pastikan file berasal dari ekspor pesanan BigSeller.');
        }

        $trackingColumns = self::trackingColumns($header);

        $orders = [];
        foreach ($rows as $row) {
            $r = [];
            foreach ($header as $i => $name) {
                $r[$name] = $this->clean($row[$i] ?? null);
            }
            $number = strtoupper((string) $r['Nomor Pesanan']);
            if ($number === '') {
                continue;
            }

            $data = [
                'order_number' => $number,
                'marketplace' => trim(($r['Marketplace'] ?? '') . ' ' . ($r['Toko Marketplace'] ?? '')),
                'status' => $r['Status Pesanan'] ?? null,
                'cancelled' => !empty($r['Waktu Pembatalan']) || str_contains(strtolower((string) ($r['Status Pesanan'] ?? '')), 'batal'),
                'customer_name' => ($r['Nama Penerima'] ?? null) ?: ($r['Nama Pembeli'] ?? null) ?: 'Pembeli marketplace',
                'buyer' => $r['Nama Pembeli'] ?? null,
                'customer_phone' => $r['Nomor Telepon'] ?? null,
                'shipping_address' => $r['Alamat Lengkap'] ?? null,
                'courier' => $r['Jasa Kirim yang Dipilih Pembeli'] ?? ($r['Nama Jasa Kirim'] ?? null),
                'tracking_number' => $this->firstOf($r, $trackingColumns),
                'ordered_at' => $r['Waktu Pesanan Dibuat'] ?? null,
                'paid_at' => $this->firstOf($r, self::PAID_COLUMNS),
                'ship_by' => $this->firstOf($r, self::DEADLINE_COLUMNS),
                'buyer_message' => $r['Pesan dari Pembeli'] ?? null,
                'seller_note' => $r['Catatan Penjual'] ?? null,
                'sample_reason' => self::sampleReason($r),
            ];

            if (!isset($orders[$number])) {
                $orders[$number] = $data + ['items' => []];
            } else {
                foreach ($data as $key => $value) {
                    $orders[$number][$key] ??= $value;
                }
                $orders[$number]['cancelled'] = $orders[$number]['cancelled'] || $data['cancelled'];
            }
            $orders[$number]['order_type'] = $orders[$number]['sample_reason'] ? Order::TYPE_SAMPLE : Order::TYPE_CUSTOMER;

            $sku = strtoupper((string) (($r['SKU Gudang'] ?? null) ?: $r['SKU']));
            $qty = (int) $r['Jumlah'];
            $item = &$orders[$number]['source_items'][$sku];
            $item ??= [
                'source_sku' => $sku,
                'name' => trim(($r['Nama Produk'] ?? '') . ' ' . ($r['Nama Variasi'] ?? '')),
                'qty' => 0,
                'price' => (int) round((float) ($r['Harga Satuan'] ?? 0)),
            ];
            $item['qty'] += $qty;
            unset($item);
        }

        return $this->check(array_values(array_map(function ($order) {
            $order['source_items'] = array_values($order['source_items']);
            unset($order['items']);
            [$order['deadline'], $order['deadline_note']] = self::deadline($order);

            return $order;
        }, $orders)));
    }

    public function check(array $orders): array
    {
        $sources = collect($orders)->pluck('source_items')->flatten(1)->pluck('source_sku')->unique()->values();
        $direct = MasterSku::whereIn('sku', $sources)->pluck('sku')->mapWithKeys(fn($sku) => [strtoupper($sku) => true]);
        $aliases = SkuAlias::whereIn('alias', $sources->reject(fn($sku) => isset($direct[$sku]))->values())
            ->pluck('sku', 'alias')->mapWithKeys(fn($sku, $alias) => [strtoupper($alias) => strtoupper($sku)]);

        foreach ($orders as &$order) {
            $items = [];
            foreach ($order['source_items'] as $source) {
                $sku = isset($direct[$source['source_sku']]) ? $source['source_sku'] : ($aliases[$source['source_sku']] ?? $source['source_sku']);
                $item = &$items[$sku];
                $item ??= ['sku' => $sku, 'mapped_from' => [], 'qty' => 0] + $source;
                $item['qty'] += $source['qty'];
                if ($sku !== $source['source_sku']) {
                    $item['mapped_from'][] = $source['source_sku'];
                }
                unset($item);
            }
            $order['items'] = array_values($items);
        }
        unset($order);

        $skus = collect($orders)->pluck('items')->flatten(1)->pluck('sku')->unique()->values();
        $known = MasterSku::whereIn('sku', $skus)->pluck('sku')->mapWithKeys(fn($sku) => [strtoupper($sku) => true]);
        $stock = StockActive::whereIn('sku', $skus)->groupBy('sku')
            ->selectRaw('sku, SUM(qty - reserved_qty) as available')->pluck('available', 'sku');
        $existing = Order::withTrashed()->with('items:id,order_id,sku,qty_ordered', 'pickingSession:id,order_id')
            ->whereIn('order_number', array_column($orders, 'order_number'))
            ->get()->keyBy(fn($order) => strtoupper($order->order_number));
        $resiUsedBy = $this->resiUsedBy($orders);

        foreach ($orders as &$order) {
            $order['problems'] = [];
            $order['warnings'] = [];
            $order['action'] = null;
            $order['existing'] = null;
            $order['change'] = null;
            $order['resi_fill'] = null;

            if ($current = $existing[$order['order_number']] ?? null) {
                $this->checkResi($order, $current, $resiUsedBy);
                $this->compareExisting($order, $current);
            } elseif ($order['cancelled']) {
                $order['problems'][] = 'Pesanan dibatalkan';
            } else {
                $order['action'] = 'create';
            }

            if ($order['action'] !== 'cancel') {
                foreach ($order['items'] as &$item) {
                    $item['known'] = isset($known[$item['sku']]);
                    if ($item['qty'] < 1) {
                        $order['problems'][] = "Jumlah {$item['sku']} tidak valid";
                    } elseif (!$item['known']) {
                        $order['problems'][] = "SKU {$item['sku']} belum ada di Master SKU";
                    } elseif ($order['action'] === 'create' && (int) ($stock[$item['sku']] ?? 0) < $item['qty']) {
                        $order['warnings'][] = "Stok {$item['sku']} tinggal " . (int) ($stock[$item['sku']] ?? 0) . " pcs";
                    }
                }
                unset($item);
            }

            if (
                $order['action'] === 'change' && !$order['problems'] && $current->status !== 'PENDING'
                && $shortages = OrderItemChange::shortages($current, $order['change']['to'])
            ) {
                $order['problems'][] = 'Stok kurang untuk item baru: ' . StockAvailability::describe($shortages) . '. Item belum bisa diganti.';
            }

            if ($order['action'] === 'create' && !empty($order['deadline_note'])) {
                $order['warnings'][] = $order['deadline_note'];
            }

            $order['importable'] = $order['action'] === 'create' && empty($order['problems']);
            $order['updatable'] = in_array($order['action'], ['change', 'cancel'], true) && empty($order['problems']);
        }
        unset($order);

        return $orders;
    }

    private function compareExisting(array &$order, Order $current): void
    {
        $order['existing'] = [
            'id' => $current->id,
            'status' => $current->status,
            'status_label' => $current->trashed() ? 'Dihapus' : $current->status_label,
            'in_process' => $current->itemsInProcess(),
        ];
        $active = !$current->trashed() && in_array($current->status, Order::ACTIVE_STATUSES, true);

        if ($order['cancelled']) {
            if ($active) {
                $order['action'] = 'cancel';
                $order['warnings'][] = "Dibatalkan di marketplace, tapi di WMS masih {$order['existing']['status_label']}.";
                if (in_array($current->status, Order::IN_PROCESS_STATUSES, true)) {
                    $order['warnings'][] = 'Barang yang sudah diambil masuk daftar Kembalikan ke Rak.';
                }
            } else {
                $order['problems'][] = 'Pesanan dibatalkan';
            }

            return;
        }

        $from = $current->items->groupBy(fn($item) => strtoupper($item->sku))->map(fn($rows) => (int) $rows->sum('qty_ordered'))->all();
        $to = collect($order['items'])->mapWithKeys(fn($item) => [$item['sku'] => (int) $item['qty']])->all();
        if (OrderItemChange::same($from, $to)) {
            if ($order['resi_fill']) {
                $order['action'] = 'resi';
            } else {
                $order['problems'][] = 'Sudah pernah diimpor. Untuk mengirim ulang, buka order-nya lalu pakai Proses ulang';
            }

            return;
        }
        if (!$active || !in_array($current->status, OrderItemChange::STATUSES, true)) {
            $order['problems'][] = "Sudah pernah diimpor dan berstatus {$order['existing']['status_label']}, jadi itemnya tidak bisa diganti lagi.";

            return;
        }

        $order['action'] = 'change';
        $order['change'] = ['from' => $from, 'to' => $to, 'text' => OrderItemChange::diffText($from, $to)];
        if ($order['existing']['in_process']) {
            $order['warnings'][] = "Sudah {$order['existing']['status_label']}: barang lama yang tidak dipakai lagi masuk daftar Kembalikan ke Rak, item baru ditambahkan ke picking, dan paket dikemas ulang.";
        }
    }

    private function checkResi(array &$order, Order $current, array $resiUsedBy): void
    {
        $resi = self::normalizeResi($order['tracking_number']);
        if ($resi === '' || $order['cancelled'] || $current->trashed() || in_array($current->status, [...Order::SENT_STATUSES, 'CANCELLED'], true)) {
            return;
        }

        if (filled($current->tracking_number)) {
            if (self::normalizeResi($current->tracking_number) !== $resi) {
                $order['warnings'][] = "Resi di file ({$resi}) berbeda dengan resi di WMS ({$current->tracking_number}). Resi di WMS tidak diubah; ganti di halaman order jika memang berubah.";
            }

            return;
        }

        $other = $resiUsedBy[$resi] ?? null;
        if ($other && $other !== strtoupper($current->order_number)) {
            $order['warnings'][] = "Resi {$resi} sudah dipakai order {$other}, jadi tidak diisi otomatis.";

            return;
        }

        $order['resi_fill'] = $resi;
    }

    private function resiUsedBy(array $orders): array
    {
        $resis = collect($orders)->map(fn($order) => self::normalizeResi($order['tracking_number'] ?? null))
            ->filter()->unique()->values()->all();
        if (!$resis) {
            return [];
        }

        return Order::where('status', '!=', 'CANCELLED')
            ->whereRaw('UPPER(tracking_number) IN (' . implode(',', array_fill(0, count($resis), '?')) . ')', $resis)
            ->get(['order_number', 'tracking_number'])
            ->mapWithKeys(fn($o) => [self::normalizeResi($o->tracking_number) => strtoupper($o->order_number)])
            ->all();
    }

    public static function deadline(array $order): array
    {
        if ($deadline = ShipDeadline::parse($order['ship_by'] ?? null)) {
            return [$deadline->toDateTimeString(), null];
        }
        $from = ShipDeadline::parse($order['paid_at'] ?? null) ?? ShipDeadline::parse($order['ordered_at'] ?? null);
        if ($from) {
            return [ShipDeadline::forOrderedAt($from)->toDateTimeString(), null];
        }
        $raw = collect([$order['ship_by'] ?? null, $order['paid_at'] ?? null, $order['ordered_at'] ?? null])->filter()->first();

        return [null, $raw
            ? "Waktu \"{$raw}\" di file tidak terbaca, jadi batas kirim dihitung dari waktu import."
            : 'File tidak berisi waktu pesanan, jadi batas kirim dihitung dari waktu import.'];
    }

    public static function trackingColumns(array $header): array
    {
        $known = array_values(array_intersect(self::TRACKING_COLUMNS, $header));
        $similar = array_values(array_filter($header, fn($name) => !in_array($name, $known, true)
            && preg_match('/\b(resi|tracking|awb|pelacakan|waybill)\b/i', $name)
            && !preg_match('/waktu|tanggal|status|ongkos|biaya|jenis|metode/i', $name)));

        return [...$known, ...$similar];
    }

    public static function sampleReason(array $row): ?string
    {
        foreach ([...self::ORDER_TYPE_COLUMNS, ...self::SAMPLE_NOTE_COLUMNS] as $column) {
            $value = trim((string) ($row[$column] ?? ''));
            if ($value !== '' && preg_match(self::SAMPLE_PATTERN, $value)) {
                return $column . ': ' . \Illuminate\Support\Str::limit($value, 80);
            }
        }

        $total = str_replace([',', ' '], '', (string) ($row['Total Pesanan'] ?? ''));
        if ($total !== '' && is_numeric($total) && (float) $total == 0.0) {
            return 'Total pesanan Rp0';
        }

        return null;
    }

    public static function normalizeResi(?string $resi): string
    {
        return strtoupper(preg_replace('/\s+/', '', (string) $resi));
    }

    private function firstOf(array $row, array $columns): ?string
    {
        foreach ($columns as $column) {
            if (!empty($row[$column])) {
                return $row[$column];
            }
        }

        return null;
    }

    private function clean($value): ?string
    {
        $value = trim((string) $value);

        return ($value === '' || $value === '--') ? null : $value;
    }
}
