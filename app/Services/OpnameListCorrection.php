<?php

namespace App\Services;

use App\Models\AuditTrail;
use App\Models\MasterSku;
use App\Models\StockActive;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Models\WarehouseRack;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OpnameListCorrection
{
    public const EDITABLE_STATUSES = ['DRAFT', 'IN_PROGRESS'];

    private const OPEN_STATUSES = ['DRAFT', 'IN_PROGRESS', 'SUBMITTED'];

    public static function addSku(string $opnameId, string $sku, string $userId, ?string $ip): int
    {
        return DB::transaction(function () use ($opnameId, $sku, $userId, $ip) {
            $opname = self::lockEditable($opnameId);
            self::ensureProductScoped($opname);
            $sku = self::existingSku($sku);

            if (in_array($sku, $opname->skus, true)) {
                throw new \DomainException("{$sku} sudah ada di daftar opname ini.");
            }
            self::ensureNoClash($opname, $sku);

            $added = self::insertRows($opname, $sku);
            $opname->update(['sku_codes' => self::joinSkus([...$opname->skus, $sku])]);

            self::audit('ADD_SKU', $opname, $userId, $ip, null, ['sku' => $sku, 'lokasi_ditambah' => $added->count(), 'stok_sistem' => $added->sum('system_qty')]);

            return $added->count();
        });
    }

    public static function replaceSku(string $opnameId, string $oldSku, string $newSku, bool $discardCounted, string $userId, ?string $ip): array
    {
        return DB::transaction(function () use ($opnameId, $oldSku, $newSku, $discardCounted, $userId, $ip) {
            $opname = self::lockEditable($opnameId);
            self::ensureProductScoped($opname);
            $oldSku = strtoupper(trim($oldSku));
            $newSku = self::existingSku($newSku);

            if (!in_array($oldSku, $opname->skus, true)) {
                throw new \DomainException("{$oldSku} tidak ada di daftar opname ini.");
            }
            if ($oldSku === $newSku) {
                throw new \DomainException('SKU pengganti sama dengan SKU lama.');
            }
            if (in_array($newSku, $opname->skus, true)) {
                throw new \DomainException("{$newSku} sudah ada di daftar. Hapus saja {$oldSku} jika memang salah.");
            }
            self::ensureNoClash($opname, $newSku);

            $removed = self::deleteRows($opname->items()->where('sku', $oldSku)->get(), $discardCounted, $oldSku);
            $added = self::insertRows($opname, $newSku);
            $skus = array_values(array_diff($opname->skus, [$oldSku]));
            $opname->update(['sku_codes' => self::joinSkus([...$skus, $newSku])]);

            self::audit(
                'REPLACE_SKU',
                $opname,
                $userId,
                $ip,
                ['sku' => $oldSku, 'lokasi_dihapus' => $removed->count(), 'hitungan_dibuang' => self::countedSummary($removed)],
                ['sku' => $newSku, 'lokasi_ditambah' => $added->count(), 'stok_sistem' => $added->sum('system_qty')]
            );

            return ['removed' => $removed->count(), 'added' => $added->count()];
        });
    }

    public static function removeSku(string $opnameId, string $sku, bool $discardCounted, string $userId, ?string $ip): int
    {
        return DB::transaction(function () use ($opnameId, $sku, $discardCounted, $userId, $ip) {
            $opname = self::lockEditable($opnameId);
            self::ensureProductScoped($opname);
            $sku = strtoupper(trim($sku));

            if (!in_array($sku, $opname->skus, true)) {
                throw new \DomainException("{$sku} tidak ada di daftar opname ini.");
            }
            if (count($opname->skus) === 1) {
                throw new \DomainException("{$sku} satu-satunya produk di opname ini. Ganti dengan SKU yang benar, atau batalkan opname-nya.");
            }

            $removed = self::deleteRows($opname->items()->where('sku', $sku)->get(), $discardCounted, $sku);
            $opname->update(['sku_codes' => self::joinSkus(array_diff($opname->skus, [$sku]))]);

            self::audit(
                'REMOVE_SKU',
                $opname,
                $userId,
                $ip,
                ['sku' => $sku, 'lokasi_dihapus' => $removed->count(), 'hitungan_dibuang' => self::countedSummary($removed)]
            );

            return $removed->count();
        });
    }

    public static function removeItem(string $opnameId, string $itemId, bool $discardCounted, string $userId, ?string $ip): StockOpnameItem
    {
        return DB::transaction(function () use ($opnameId, $itemId, $discardCounted, $userId, $ip) {
            $opname = self::lockEditable($opnameId);
            $item = $opname->items()->find($itemId);
            if (!$item) {
                throw new \DomainException('Baris itu tidak ada di opname ini. Muat ulang halaman.');
            }
            if ($opname->items()->count() === 1) {
                throw new \DomainException('Ini baris terakhir di opname. Batalkan opname-nya jika memang tidak ada yang dihitung.');
            }

            self::deleteRows(collect([$item]), $discardCounted, "{$item->sku} di {$item->bin_code}");

            self::audit('REMOVE_ITEM', $opname, $userId, $ip, [
                'sku' => $item->sku,
                'bin_code' => $item->bin_code,
                'stok_sistem' => $item->system_qty,
                'stok_fisik' => $item->physical_qty,
            ]);

            return $item;
        });
    }

    public static function countedRows(Collection $items): Collection
    {
        return $items->whereNotNull('physical_qty');
    }

    private static function lockEditable(string $opnameId): StockOpname
    {
        $opname = StockOpname::lockForUpdate()->findOrFail($opnameId);
        if (!in_array($opname->status, self::EDITABLE_STATUSES, true)) {
            throw new \DomainException('Daftar hanya bisa dikoreksi sebelum opname dikirim untuk disetujui atau diselesaikan.');
        }

        return $opname;
    }

    private static function ensureProductScoped(StockOpname $opname): void
    {
        if (!$opname->skus) {
            throw new \DomainException('Opname ini menghitung semua produk, jadi tidak ada daftar SKU yang perlu dikoreksi. Barang yang belum ada di daftar ditambahkan lewat "Tambah barang".');
        }
    }

    private static function existingSku(string $input): string
    {
        $sku = strtoupper(trim(explode(' — ', $input)[0]));
        if ($sku === '' || !MasterSku::where('sku', $sku)->exists()) {
            throw new \DomainException(($sku ?: 'SKU') . ' tidak terdaftar di Master SKU.');
        }

        return $sku;
    }

    private static function ensureNoClash(StockOpname $opname, string $sku): void
    {
        $clash = StockOpname::whereIn('status', self::OPEN_STATUSES)
            ->where('id', '!=', $opname->id)
            ->orderBy('created_at')
            ->get(['id', 'opname_number', 'rack_codes', 'sku_codes', 'status'])
            ->first(fn($other) => $other->overlaps($opname->racks, [$sku]));

        if ($clash) {
            throw new \DomainException("{$sku} sedang dihitung di opname {$clash->opname_number} ({$clash->scope_label}). Selesaikan opname itu dulu.");
        }
    }

    private static function insertRows(StockOpname $opname, string $sku): Collection
    {
        $stocks = StockActive::where('sku', $sku)->where('qty', '>', 0)->orderBy('bin_code')->get();
        if ($opname->racks) {
            $stocks = $stocks->filter(fn($stock) => in_array(WarehouseRack::codeFromBin($stock->bin_code), $opname->racks));
        }

        return $stocks->values()->map(fn($stock) => StockOpnameItem::create([
            'stock_opname_id' => $opname->id,
            'sku' => $sku,
            'bin_code' => $stock->bin_code,
            'system_qty' => $stock->qty,
            'physical_qty' => null,
            'difference' => 0,
        ]));
    }

    private static function deleteRows(Collection $items, bool $discardCounted, string $what): Collection
    {
        $counted = self::countedRows($items);
        if ($counted->isNotEmpty() && !$discardCounted) {
            throw new \DomainException("{$what} sudah dihitung di {$counted->count()} lokasi (fisik {$counted->sum('physical_qty')} pcs). Centang konfirmasi untuk membuang hitungan itu.");
        }

        StockOpnameItem::whereIn('id', $items->pluck('id'))->delete();

        return $items;
    }

    private static function countedSummary(Collection $items): array
    {
        return self::countedRows($items)
            ->map(fn($item) => "{$item->bin_code}: fisik {$item->physical_qty} (sistem {$item->system_qty})")
            ->values()->all();
    }

    private static function joinSkus(array $skus): string
    {
        return collect($skus)->unique()->sort()->implode(',');
    }

    private static function audit(string $action, StockOpname $opname, string $userId, ?string $ip, ?array $old, ?array $new = null): void
    {
        $base = ['opname_number' => $opname->opname_number];
        AuditTrail::create([
            'user_id' => $userId,
            'action' => $action,
            'module' => 'STOCK_OPNAME',
            'old_values' => $old !== null ? $base + $old : null,
            'new_values' => $new !== null ? $base + $new : $base,
            'ip_address' => $ip,
        ]);
    }
}
