<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class MasterSkuSummary
{
    public const CACHE_KEY = 'master-skus.index.side.v1';

    private const CACHE_SECONDS = 30;

    public static function get(bool $fresh = true): array
    {
        if (! $fresh && ($cached = Cache::get(self::CACHE_KEY))) {
            return $cached;
        }

        $summary = self::compute();
        Cache::put(self::CACHE_KEY, $summary, self::CACHE_SECONDS);

        return $summary;
    }

    private static function compute(): array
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

        return compact('stats', 'topProducts', 'lowStockProducts');
    }
}
