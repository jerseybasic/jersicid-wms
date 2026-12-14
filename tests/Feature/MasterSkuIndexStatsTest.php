<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\Concerns\CreatesWarehouseData;
use Tests\TestCase;

/**
 * Kartu angka Master SKU dihitung dengan satu agregasi stok (bukan subquery per SKU),
 * dan pencarian langsung memakai ringkasan terakhir tanpa menghitung ulang.
 */
class MasterSkuIndexStatsTest extends TestCase
{
    use CreatesWarehouseData, RefreshDatabase;

    public function test_stats_count_low_stock_across_bins(): void
    {
        $this->actingAs($this->userWithRole('OWNER'));

        // Stok 3 + 4 = 7 di dua rak, minimum 10: menipis
        $this->makeSku('JER-LOW-M')->update(['min_stock' => 10]);
        $this->putStock('JER-LOW-M', 'A-01-01', 3);
        $this->putStock('JER-LOW-M', 'A-01-02', 4);
        // Tanpa stok sama sekali, minimum 2: menipis
        $this->makeSku('JER-EMPTY-M')->update(['min_stock' => 2]);
        // Stok cukup
        $this->makeSku('JER-OK-M')->update(['min_stock' => 5]);
        $this->putStock('JER-OK-M', 'A-01-03', 9);
        // Minimum 0 tidak dihitung, nonaktif tidak dihitung
        $this->makeSku('JER-NOMIN-M');
        $this->makeSku('JER-OFF-M')->update(['min_stock' => 5, 'status' => 'NONAKTIF']);

        $stats = $this->get(route('master-skus.index'))->assertOk()->viewData('stats');

        $this->assertSame(['total' => 5, 'aktif' => 4, 'nonaktif' => 1, 'low_stock' => 2], $stats);
    }

    public function test_live_search_reuses_cached_summary(): void
    {
        $this->actingAs($this->userWithRole('OWNER'));
        $this->makeSku('JER-A-M');

        $this->get(route('master-skus.index'))->assertOk();
        $this->assertSame(1, Cache::get('master-skus.index.side.v1')['stats']['total']);

        // SKU baru: pencarian langsung masih memakai ringkasan tersimpan, buka halaman menghitung ulang
        $this->makeSku('JER-B-M');
        $live = $this->get(route('master-skus.index', ['search' => 'CLUB']), ['X-Live-Search' => '1'])->assertOk();
        $this->assertSame(1, $live->viewData('stats')['total']);

        $this->assertSame(2, $this->get(route('master-skus.index'))->viewData('stats')['total']);
    }
}
