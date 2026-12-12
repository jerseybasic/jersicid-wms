<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesWarehouseData;
use Tests\TestCase;

class DashboardStockValueTest extends TestCase
{
    use CreatesWarehouseData, RefreshDatabase;

    public function test_owner_stock_value_uses_cost_price_not_selling_price(): void
    {
        $this->makeSku('JSC-HPP-L', 154440)->update(['cost_price' => 80000]);
        $this->putStock('JSC-HPP-L', 'A-01-01', 100);
        // Ada stok tapi HPP belum diisi: tidak menambah nilai, dan disebut di keterangan
        $this->makeSku('JSC-NOHPP-L', 150000);
        $this->putStock('JSC-NOHPP-L', 'A-01-02', 5);

        $this->actingAs($this->userWithRole('OWNER'))->get(route('dashboard.owner'))->assertOk()
            ->assertViewHas('stockValue', 8000000)
            ->assertViewHas('skusWithoutCost', 1)
            ->assertSee('HPP belum diisi di 1 SKU');
    }

    public function test_warehouse_dashboard_does_not_show_stock_value(): void
    {
        $this->makeSku('JSC-HPP-L', 154440)->update(['cost_price' => 80000]);
        $this->putStock('JSC-HPP-L', 'A-01-01', 100);

        foreach (['SUPERVISOR', 'ADMIN_GUDANG', 'STAFF_GUDANG'] as $role) {
            $this->actingAs($this->userWithRole($role))->get(route('dashboard.gudang'))->assertOk()
                ->assertViewMissing('stockValue')
                ->assertDontSee('Nilai Rp');
        }
    }

    public function test_movement_report_keeps_rows_of_deleted_sku(): void
    {
        $owner = $this->userWithRole('OWNER');
        $sku = $this->makeSku('JSC-HAPUS-L');
        $this->putStock('JSC-HAPUS-L', 'A-01-01', 4);

        $this->actingAs($owner)->delete(route('master-skus.destroy', $sku->id))->assertSessionHas('success');
        $this->assertDatabaseMissing('master_skus', ['sku' => 'JSC-HAPUS-L']);

        $this->get(route('reports.movement'))->assertOk()
            ->assertSee('JSC-HAPUS-L')
            ->assertSee('(SKU dihapus)');
    }
}
