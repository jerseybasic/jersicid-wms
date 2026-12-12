<?php

namespace App\Services;

use App\Models\MasterSku;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\PurchaseOrder;
use App\Models\StockActive;
use App\Models\User;
use App\Models\WarehouseRack;
use Illuminate\Database\Eloquent\Builder;

/**
 * Pencarian cepat di kotak cari atas: order (nomor, resi, nama pembeli), SKU (kode, nama produk,
 * artikel, versi, ukuran), lokasi rak/bin, PO, dan retur. Hasil dikelompokkan; "exact" menandai
 * kode yang persis sama dengan yang diketik/di-scan.
 *
 * Kata kunci dipecah per kata: "persija home xl" cocok dengan SKU yang mengandung ketiga kata itu
 * di kolom mana saja, tidak harus berurutan. Hasil yang kodenya persis atau diawali kata kunci
 * ditaruh paling atas.
 */
class QuickSearch
{
    public const MIN_LENGTH = 2;

    /** Batas jumlah kata yang dipakai, supaya query tetap ringan */
    private const MAX_WORDS = 5;

    private const PO_ROLES = ['OWNER', 'SUPERVISOR', 'ADMIN_GUDANG'];

    /**
     * @return array<int, array{label:string, items:array<int, array{title:string, subtitle:string, url:string, exact:bool}>}>
     */
    public static function run(string $query, User $user, int $limit = 5): array
    {
        $query = trim(preg_replace('/\s+/u', ' ', $query));
        if (mb_strlen($query) < self::MIN_LENGTH) {
            return [];
        }
        $code = mb_strtoupper($query);
        $words = self::words($query);
        $prefix = self::escapeLike($code) . '%';

        $groups = [];

        $orders = self::matchWords(Order::query(), ['order_number', 'tracking_number', 'customer_name'], $words)
            ->orderByRaw(
                "CASE WHEN UPPER(order_number) = ? OR UPPER(tracking_number) = ? THEN 0
                      WHEN UPPER(order_number) LIKE ? ESCAPE '!' OR UPPER(tracking_number) LIKE ? ESCAPE '!' THEN 1 ELSE 2 END",
                [$code, $code, $prefix, $prefix])
            ->latest()
            ->limit($limit)
            ->get(['id', 'order_number', 'tracking_number', 'customer_name', 'courier', 'status']);
        $groups[] = ['label' => 'Order', 'items' => $orders->map(fn ($o) => [
            'title' => $o->order_number,
            'subtitle' => collect([$o->customer_name, $o->status_label, $o->tracking_number ? "Resi {$o->tracking_number}" : null])->filter()->implode(' · '),
            'url' => route('gudang.outbound.show', $o->id),
            'exact' => mb_strtoupper($o->order_number) === $code || mb_strtoupper((string) $o->tracking_number) === $code,
        ])->all()];

        $skus = self::matchWords(MasterSku::query(), ['sku', 'product_name', 'article', 'version', 'sub_version', 'size'], $words)
            ->orderByRaw(
                "CASE WHEN UPPER(sku) = ? THEN 0 WHEN UPPER(sku) LIKE ? ESCAPE '!' THEN 1
                      WHEN UPPER(product_name) LIKE ? ESCAPE '!' THEN 2 ELSE 3 END",
                [$code, $prefix, $prefix])
            ->orderBy('sku')
            ->limit($limit)
            ->get(['sku', 'product_name', 'version', 'size']);
        $stock = $skus->isEmpty() ? collect()
            : StockActive::whereIn('sku', $skus->pluck('sku'))->groupBy('sku')->selectRaw('sku, SUM(qty) as total')->pluck('total', 'sku');
        $groups[] = ['label' => 'SKU', 'items' => $skus->map(fn ($s) => [
            'title' => $s->sku,
            'subtitle' => trim(preg_replace('/\s+/', ' ', "{$s->product_name} {$s->version} {$s->size}")) . ' · stok ' . (int) ($stock[$s->sku] ?? 0) . ' pcs',
            'url' => route('gudang.scanner', ['kode' => $s->sku]),
            'exact' => mb_strtoupper($s->sku) === $code,
        ])->all()];

        if ($locations = self::locations($code, $limit)) {
            $groups[] = ['label' => 'Lokasi', 'items' => $locations];
        }

        if (in_array($user->role, self::PO_ROLES, true)) {
            $pos = self::matchWords(PurchaseOrder::query(), ['po_number', 'supplier_name'], $words)
                ->orderByRaw("CASE WHEN UPPER(po_number) = ? THEN 0 WHEN UPPER(po_number) LIKE ? ESCAPE '!' THEN 1 ELSE 2 END", [$code, $prefix])
                ->latest()->limit($limit)->get(['id', 'po_number', 'supplier_name', 'status']);
            $groups[] = ['label' => 'Purchase Order', 'items' => $pos->map(fn ($po) => [
                'title' => $po->po_number,
                'subtitle' => collect([$po->supplier_name, $po->status_label])->filter()->implode(' · '),
                'url' => route('po.show', $po->id),
                'exact' => mb_strtoupper($po->po_number) === $code,
            ])->all()];
        }

        $returns = self::matchWords(OrderReturn::with('order:id,order_number'), ['return_number'], $words)
            ->orderByRaw("CASE WHEN UPPER(return_number) = ? THEN 0 ELSE 1 END", [$code])
            ->latest()->limit($limit)->get(['id', 'return_number', 'order_id', 'reason']);
        $groups[] = ['label' => 'Retur', 'items' => $returns->map(fn ($r) => [
            'title' => $r->return_number,
            'subtitle' => collect([$r->order?->order_number, $r->reason_label])->filter()->implode(' · '),
            'url' => route('gudang.retur.show', $r->id),
            'exact' => mb_strtoupper($r->return_number) === $code,
        ])->all()];

        return array_values(array_filter($groups, fn ($group) => $group['items']));
    }

    /** URL hasil yang kodenya persis sama, jika hanya ada satu */
    public static function exactUrl(array $groups): ?string
    {
        $exact = collect($groups)->pluck('items')->flatten(1)->where('exact', true)->unique('url');

        return $exact->count() === 1 ? $exact->first()['url'] : null;
    }

    /** Kata-kata kunci (huruf besar, tanpa duplikat), paling banyak MAX_WORDS */
    public static function words(string $query): array
    {
        $words = preg_split('/\s+/u', mb_strtoupper(trim($query)), -1, PREG_SPLIT_NO_EMPTY);

        return array_slice(array_values(array_unique($words)), 0, self::MAX_WORDS);
    }

    /** Setiap kata harus ada di salah satu kolom (kata boleh tidak berurutan) */
    private static function matchWords(Builder $query, array $columns, array $words): Builder
    {
        foreach ($words as $word) {
            $like = '%' . self::escapeLike($word) . '%';
            $query->where(function (Builder $q) use ($columns, $like) {
                foreach ($columns as $column) {
                    $q->orWhereRaw("UPPER({$column}) LIKE ? ESCAPE '!'", [$like]);
                }
            });
        }

        return $query;
    }

    /** % dan _ di kata kunci dicari apa adanya, bukan sebagai wildcard */
    private static function escapeLike(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    /**
     * Rak/bin: kode persis (A, A-01-01), lalu bin berisi stok yang diawali kode yang diketik
     * (A-01 → A-01-01, A-01-02, ...). Hanya untuk kode berbentuk lokasi, supaya tidak membanjiri hasil.
     */
    private static function locations(string $code, int $limit): array
    {
        $items = [];
        $isRack = WarehouseRack::where('code', $code)->exists();
        if ($isRack || WarehouseRack::isKnownBin($code)) {
            $items[$code] = [
                'title' => $code,
                'subtitle' => $isRack ? 'Rak: lihat isi semua bin' : 'Bin: lihat isinya',
                'url' => route('gudang.scanner', ['kode' => $code]),
                'exact' => true,
            ];
        }

        if (preg_match('/^[A-Z]{1,3}\d*-[A-Z0-9-]*$/', $code)) {
            $bins = StockActive::whereRaw("UPPER(bin_code) LIKE ? ESCAPE '!'", [self::escapeLike($code) . '%'])
                ->where('qty', '>', 0)
                ->distinct()->orderBy('bin_code')->limit($limit)->pluck('bin_code');
            foreach ($bins as $bin) {
                $bin = mb_strtoupper($bin);
                $items[$bin] ??= [
                    'title' => $bin,
                    'subtitle' => 'Bin: lihat isinya',
                    'url' => route('gudang.scanner', ['kode' => $bin]),
                    'exact' => false,
                ];
            }
        }

        return array_slice(array_values($items), 0, $limit);
    }
}
