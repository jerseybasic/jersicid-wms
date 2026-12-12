<?php

namespace Tests\Feature;

use App\Models\WarehouseRack;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesWarehouseData;
use Tests\TestCase;

class BinCodeNormalizeTest extends TestCase
{
    use CreatesWarehouseData, RefreshDatabase;

    public function test_bin_codes_are_written_in_one_form(): void
    {
        $this->assertSame('A-01-01', WarehouseRack::normalizeBin('a-1-1'));
        $this->assertSame('A-01-01', WarehouseRack::normalizeBin(' A-1-01 '));
        $this->assertSame('B2-10-03', WarehouseRack::normalizeBin('b2-10-3'));
        // Bentuk lain tidak diubah selain huruf besar
        $this->assertSame('RAK-A-01', WarehouseRack::normalizeBin('rak-a-01'));
        $this->assertSame('DEFAULT-01', WarehouseRack::normalizeBin('DEFAULT-01'));
        $this->assertSame('A-001-01', WarehouseRack::normalizeBin('A-001-01'));
        $this->assertSame('', WarehouseRack::normalizeBin(null));
    }

    public function test_inbound_with_short_bin_lands_in_the_same_bin(): void
    {
        $this->makeSku('JSC-A-L');
        $this->putStock('JSC-A-L', 'A-01-01', 5);
        $warehouse = $this->makeWarehouse();

        $this->actingAs($this->userWithRole('ADMIN_GUDANG'))->post(route('gudang.inbound.store'), [
            'final_check' => '1',
            'receipt_number' => 'SJ-BIN',
            'supplier_name' => 'JB Printing',
            'received_date' => now()->toDateString(),
            'warehouse_id' => $warehouse->id,
            'items' => [['sku' => 'JSC-A-L', 'bin_code' => 'a-1-1', 'qty_received' => 3]],
        ])->assertRedirectContains('/gudang/inbound/');

        $this->assertSame(8, $this->stockQty('JSC-A-L', 'A-01-01'));
        $this->assertDatabaseMissing('stock_actives', ['bin_code' => 'A-1-1']);
    }
}
