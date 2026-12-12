<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesWarehouseData;
use Tests\TestCase;

/**
 * Kotak cari di halaman daftar langsung memperbarui hasil saat mengetik (resources/js/live-search.js).
 * Halaman menandai bagian yang diganti dengan data-live-results, dan pencarian tetap jalan lewat URL biasa.
 */
class LiveSearchPagesTest extends TestCase
{
    use CreatesWarehouseData, RefreshDatabase;

    public function test_list_pages_mark_the_results_area_for_live_search(): void
    {
        $this->actingAs($this->userWithRole('OWNER'));

        foreach (['po.index', 'gudang.outbound', 'gudang.inbound', 'gudang.picking', 'gudang.packing', 'gudang.opname',
            'gudang.retur', 'gudang.transfer', 'suppliers.index', 'sku-aliases.index', 'reports.movement', 'audit-trails.index'] as $route) {
            $this->get(route($route, ['search' => 'abc']))->assertOk()->assertSee('data-live-results', false);
        }
    }

    public function test_header_search_is_not_taken_over_by_live_search(): void
    {
        $this->actingAs($this->userWithRole('OWNER'))->get(route('gudang.outbound'))
            ->assertSee('@submit="submit($event)" data-live-off', false);
    }
}
