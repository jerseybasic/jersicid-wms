<?php

namespace App\Services;

use App\Models\MasterSku;
use App\Models\SystemSetting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class LowStock
{
    public static function defaultThreshold(): int
    {
        return max(0, (int) SystemSetting::get('low_stock_threshold', 0));
    }

    public static function query(): Builder
    {
        $default = self::defaultThreshold();

        $stockPerSku = DB::table('stock_actives')
            ->select('sku', DB::raw('SUM(qty) as total_qty'))
            ->groupBy('sku');

        $limit = 'CASE WHEN master_skus.min_stock > 0 THEN master_skus.min_stock' . ' WHEN stock_sum.sku IS NOT NULL THEN ' . $default . ' ELSE 0 END';

        return MasterSku::select('master_skus.*', DB::raw('COALESCE(stock_sum.total_qty, 0) as current_stock'), DB::raw($limit . ' as limit_qty'))
            ->leftJoinSub($stockPerSku, 'stock_sum', 'stock_sum.sku', '=', 'master_skus.sku')
            ->where('master_skus.status', 'AKTIF')
            ->whereRaw($limit . ' > 0')
            ->whereRaw('COALESCE(stock_sum.total_qty, 0) <= ' . $limit);
    }

    public static function count(): int
    {
        return self::query()->count();
    }

    public static function cachedCount(): int
    {
        return (int) Cache::remember('low-stock:count', 60, fn() => self::count());
    }
    public static function suggestedQty(int $currentStock, int $limit): int
    {
        return max(1, $limit * 2 - $currentStock);
    }
}
