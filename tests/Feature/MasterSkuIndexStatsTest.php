<?php

namespace Tests\Feature;

use App\Services\MasterSkuSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesWarehouseData;
use Tests\TestCase;

/**
 * Ringkasan Master SKU dihitung dengan satu agregasi stok (bukan subquery per SKU),
 * dan pencarian langsung memakai ringkasan terakhir tanpa menghitung ulang.
 * (Daftar Master SKU sendiri memakai GROUP_CONCAT khusus MySQL, jadi diuji lewat service.)
 */
class MasterSkuIndexStatsTest extends TestCase
{
    use CreatesWarehouseData, RefreshDatabase;

    public function test_stats_count_low_stock_across_bins(): void
    {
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

        $summary = MasterSkuSummary::get();

        $this->assertSame(['total' => 5, 'aktif' => 4, 'nonaktif' => 1, 'low_stock' => 2], $summary['stats']);
        $this->assertEquals(16, $summary['topProducts']->first()->total_stock);
    }

    public function test_live_search_reuses_cached_summary(): void
    {
        $this->makeSku('JER-A-M');
        $this->assertSame(1, MasterSkuSummary::get()['stats']['total']);

        $this->makeSku('JER-B-M');
        // Pencarian langsung: ringkasan tersimpan dipakai
        $this->assertSame(1, MasterSkuSummary::get(fresh: false)['stats']['total']);
        // Buka halaman: dihitung ulang
        $this->assertSame(2, MasterSkuSummary::get()['stats']['total']);
    }
}
