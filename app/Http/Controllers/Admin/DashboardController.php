<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MasterSku;
use App\Models\StockActive;
use App\Models\StockMovement;
use App\Models\Order;
use App\Models\PickingSession;
use App\Models\PackingSession;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\AuditTrail;
use App\Services\LowStock;
use App\Services\WorkQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    private const STATS_CACHE_SECONDS = 60;

    public function owner(Request $request)
    {
        $stats = Cache::remember('dashboard.owner.stats.v2', self::STATS_CACHE_SECONDS, function () {
            [$todayInbound, $todayOutbound] = $this->movementTotalsBetween(today(), today()->endOfDay());
            [$last7Days, $inboundData, $outboundData] = $this->movementChartLast7Days();

            return [
                'totalStock' => StockActive::sum('qty'),

                'stockValue' => (int) $this->activeStock()->sum(DB::raw('stock_actives.qty * master_skus.cost_price')),

                'skusWithoutCost' => $this->activeStock()
                    ->where('stock_actives.qty', '>', 0)
                    ->where('master_skus.cost_price', 0)
                    ->distinct()
                    ->count('stock_actives.sku'),

                'lowStockCount' => $this->lowStockCount(),

                'todayInbound' => $todayInbound,
                'todayOutbound' => $todayOutbound,

                'inProduction' => PurchaseOrder::where('status', 'IN_PRODUCTION')->count(),
                'activeSuppliers' => Supplier::where('status', 'AKTIF')->count(),

                'activeOrders' => Order::whereIn('status', Order::ACTIVE_STATUSES)->count(),

                'last7Days' => $last7Days,
                'inboundData' => $inboundData,
                'outboundData' => $outboundData,

                'categoryDistribution' => MasterSku::select('master_skus.size_category', DB::raw('COALESCE(SUM(stock_actives.qty), 0) as total_qty'))
                    ->leftJoin('stock_actives', 'master_skus.sku', '=', 'stock_actives.sku')
                    ->where('master_skus.status', 'AKTIF')
                    ->groupBy('master_skus.size_category')
                    ->orderByDesc('total_qty')
                    ->get(),

                'topSkus' => $this->skusWithStock()
                    ->orderByDesc('current_stock')
                    ->limit(5)
                    ->get(),

                'lowStockItems' => $this->lowStockQuery()
                    ->orderBy('current_stock')
                    ->limit(5)
                    ->get(),
            ];
        });

        extract($stats);

        $recentActivities = AuditTrail::with('user:id,name')
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        return view('dashboard.owner', compact(
            'totalStock',
            'stockValue',
            'skusWithoutCost',
            'lowStockCount',
            'todayInbound',
            'todayOutbound',
            'inProduction',
            'activeSuppliers',
            'activeOrders',
            'last7Days',
            'inboundData',
            'outboundData',
            'categoryDistribution',
            'topSkus',
            'lowStockItems',
            'recentActivities'
        ) + ['workItems' => WorkQueue::for($request->user())]);
    }

    public function gudang(Request $request)
    {
        $stats = Cache::remember('dashboard.gudang.stats', self::STATS_CACHE_SECONDS, function () {
            [$inboundToday, $outboundToday] = $this->movementTotalsBetween(today(), today()->endOfDay());
            $todayRange = [today(), today()->endOfDay()];

            $pickingCounts = DB::table('picking_sessions')
                ->selectRaw('status, COUNT(*) as total')
                ->whereIn('status', ['PENDING', 'IN_PROGRESS'])
                ->groupBy('status')
                ->pluck('total', 'status');
            $packingCounts = DB::table('packing_sessions')
                ->selectRaw('status, COUNT(*) as total')
                ->whereIn('status', ['PENDING', 'IN_PROGRESS'])
                ->groupBy('status')
                ->pluck('total', 'status');

            return [
                'totalStock' => StockActive::sum('qty'),
                'lowStock' => $this->lowStockCount(),

                'inboundToday' => $inboundToday,
                'outboundToday' => $outboundToday,

                'pickingPending' => (int) ($pickingCounts['PENDING'] ?? 0),
                'packingPending' => (int) ($packingCounts['PENDING'] ?? 0),
                'inProgress' => (int) ($pickingCounts['IN_PROGRESS'] ?? 0) + (int) ($packingCounts['IN_PROGRESS'] ?? 0),
                'completedToday' => DB::table('picking_sessions')->whereBetween('completed_at', $todayRange)->count()
                    + DB::table('packing_sessions')->whereBetween('completed_at', $todayRange)->count(),

                'lowStockProducts' => $this->lowStockQuery()
                    ->orderBy('current_stock')
                    ->limit(5)
                    ->get(),
            ];
        });

        extract($stats);

        $recentMovements = StockMovement::with(['user:id,name', 'masterSku:sku,product_name'])
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        return view('dashboard.gudang', compact(
            'totalStock',
            'lowStock',
            'inboundToday',
            'outboundToday',
            'pickingPending',
            'packingPending',
            'inProgress',
            'completedToday',
            'lowStockProducts',
            'recentMovements'
        ) + ['workItems' => WorkQueue::for($request->user())]);
    }

    private function skusWithStock()
    {
        $stockPerSku = DB::table('stock_actives')
            ->select('sku', DB::raw('SUM(qty) as total_qty'))
            ->groupBy('sku');

        return MasterSku::select('master_skus.*', DB::raw('COALESCE(stock_sum.total_qty, 0) as current_stock'))
            ->leftJoinSub($stockPerSku, 'stock_sum', 'stock_sum.sku', '=', 'master_skus.sku')
            ->where('master_skus.status', 'AKTIF');
    }

    private function activeStock()
    {
        return DB::table('stock_actives')
            ->join('master_skus', 'stock_actives.sku', '=', 'master_skus.sku')
            ->where('master_skus.status', 'AKTIF');
    }

    private function lowStockQuery()
    {
        return LowStock::query();
    }

    private function lowStockCount(): int
    {
        return $this->lowStockQuery()->count();
    }
    private function movementTotalsBetween($start, $end): array
    {
        $totals = StockMovement::selectRaw('type, SUM(qty) as total')
            ->whereIn('type', ['INBOUND', 'OUTBOUND'])
            ->whereBetween('created_at', [$start, $end])
            ->groupBy('type')
            ->pluck('total', 'type');

        return [(int) ($totals['INBOUND'] ?? 0), (int) ($totals['OUTBOUND'] ?? 0)];
    }

    private function movementChartLast7Days(): array
    {
        $start = today()->subDays(6);

        $rows = StockMovement::selectRaw('DATE(created_at) as day, type, SUM(qty) as total')
            ->whereIn('type', ['INBOUND', 'OUTBOUND'])
            ->whereBetween('created_at', [$start, today()->endOfDay()])
            ->groupBy('day', 'type')
            ->get()
            ->groupBy(fn ($row) => $row->day . '|' . $row->type);

        $labels = collect();
        $inbound = [];
        $outbound = [];

        for ($i = 6; $i >= 0; $i--) {
            $date = now()->subDays($i);
            $key = $date->format('Y-m-d');

            $labels->push($date->format('d M'));
            $inbound[] = (int) ($rows->get($key . '|INBOUND')?->first()->total ?? 0);
            $outbound[] = (int) ($rows->get($key . '|OUTBOUND')?->first()->total ?? 0);
        }

        return [$labels, $inbound, $outbound];
    }
}
