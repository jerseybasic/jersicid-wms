<?php

namespace Tests\Feature;

use App\Models\AuditTrail;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesWarehouseData;
use Tests\TestCase;

class OpnameListCorrectionTest extends TestCase
{
    use CreatesWarehouseData, RefreshDatabase;

    private function opnameFor(array $skus, array $racks = []): StockOpname
    {
        $this->post(route('gudang.opname.store'), [
            'warehouse_id' => $this->makeWarehouse()->id,
            'scope' => count($skus) === 1 ? 'ONE' : 'SOME',
            'skus' => $skus,
            'racks' => $racks,
        ])->assertSessionHas('success');

        $codes = collect($skus)->sort()->implode(',');

        return StockOpname::where('sku_codes', $codes)->firstOrFail();
    }

    public function test_forgotten_sku_is_added_with_current_system_stock(): void
    {
        $admin = $this->userWithRole('ADMIN_GUDANG');
        $this->makeSku('JSC-A-L');
        $this->makeSku('JSC-B-L');
        $this->putStock('JSC-A-L', 'A1-01', 10);

        $this->actingAs($admin);
        $opname = $this->opnameFor(['JSC-A-L']);

        // Stok SKU yang terlupa berubah setelah opname dibuat: snapshot diambil saat ditambahkan
        $this->putStock('JSC-B-L', 'A1-02', 4);
        $this->putStock('JSC-B-L', 'B1-01', 2);

        $this->get(route('gudang.opname.show', $opname->id))->assertOk()->assertSee('Tambah produk');
        $this->post(route('gudang.opname.add-sku', $opname->id), ['sku' => 'JSC-B-L — CLUB TEST L'])
            ->assertSessionHas('success', fn ($m) => str_contains($m, '2 lokasi'));

        $opname->refresh();
        $this->assertSame(['JSC-A-L', 'JSC-B-L'], $opname->skus);
        $this->assertSame(4, (int) $opname->items()->where('sku', 'JSC-B-L')->where('bin_code', 'A1-02')->value('system_qty'));
        $this->assertSame(3, $opname->items()->count());
        $this->assertDatabaseHas('audit_trails', ['action' => 'ADD_SKU', 'module' => 'STOCK_OPNAME', 'user_id' => $admin->id]);

        // Tidak bisa ditambah dua kali, dan SKU yang tidak terdaftar ditolak
        $this->post(route('gudang.opname.add-sku', $opname->id), ['sku' => 'JSC-B-L'])->assertSessionHas('error');
        $this->post(route('gudang.opname.add-sku', $opname->id), ['sku' => 'NGASAL'])->assertSessionHas('error', fn ($m) => str_contains($m, 'tidak terdaftar'));
    }

    public function test_added_sku_respects_opname_racks_and_other_open_opnames(): void
    {
        $this->actingAs($this->userWithRole('OWNER'));
        $this->makeSku('JSC-A-L');
        $this->makeSku('JSC-B-L');
        $this->putStock('JSC-A-L', 'A1-01', 10);
        $this->putStock('JSC-B-L', 'A1-02', 4);
        $this->putStock('JSC-B-L', 'B1-01', 2);

        $opname = $this->opnameFor(['JSC-A-L'], ['A1']);
        $this->post(route('gudang.opname.add-sku', $opname->id), ['sku' => 'JSC-B-L'])->assertSessionHas('success');
        $this->assertSame(['A1-02'], $opname->items()->where('sku', 'JSC-B-L')->pluck('bin_code')->all());

        // SKU yang sedang dihitung opname lain di rak yang sama tidak bisa ditambahkan
        $this->makeSku('JSC-C-L');
        $this->putStock('JSC-C-L', 'A1-03', 1);
        $other = $this->opnameFor(['JSC-C-L']);
        $this->post(route('gudang.opname.add-sku', $opname->id), ['sku' => 'JSC-C-L'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, $other->opname_number));
    }

    public function test_wrong_sku_is_replaced_and_counted_rows_need_confirmation(): void
    {
        $staff = $this->userWithRole('STAFF_GUDANG');
        $this->makeSku('JSC-A-L');
        $this->makeSku('JSC-A-XL');
        $this->makeSku('JSC-WRONG');
        $this->putStock('JSC-A-L', 'A1-01', 10);
        $this->putStock('JSC-WRONG', 'A1-02', 3);
        $this->putStock('JSC-A-XL', 'A1-03', 7);

        $this->actingAs($staff);
        $opname = $this->opnameFor(['JSC-A-L', 'JSC-WRONG']);
        $this->post(route('gudang.opname.start', $opname->id));
        $wrong = $opname->items()->where('sku', 'JSC-WRONG')->first();
        $this->post(route('gudang.opname.update', $opname->id), ['items' => [['id' => $wrong->id, 'physical_qty' => 3]]]);

        // Sudah dihitung: tanpa konfirmasi ditolak, daftar tidak berubah
        $this->post(route('gudang.opname.replace-sku', $opname->id), ['old_sku' => 'JSC-WRONG', 'new_sku' => 'JSC-A-XL'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Centang konfirmasi'));
        $this->assertSame(['JSC-A-L', 'JSC-WRONG'], $opname->fresh()->skus);

        $this->post(route('gudang.opname.replace-sku', $opname->id), ['old_sku' => 'JSC-WRONG', 'new_sku' => 'JSC-A-XL', 'discard_counted' => '1'])
            ->assertSessionHas('success');

        $opname->refresh();
        $this->assertSame(['JSC-A-L', 'JSC-A-XL'], $opname->skus);
        $this->assertFalse($opname->items()->where('sku', 'JSC-WRONG')->exists());
        $this->assertSame(7, (int) $opname->items()->where('sku', 'JSC-A-XL')->value('system_qty'));

        $audit = AuditTrail::where('action', 'REPLACE_SKU')->firstOrFail();
        $this->assertSame('JSC-WRONG', $audit->valuesOf('old_values')['sku']);
        $this->assertSame(['A1-02: fisik 3 (sistem 3)'], $audit->valuesOf('old_values')['hitungan_dibuang']);
        $this->assertSame('JSC-A-XL', $audit->valuesOf('new_values')['sku']);
    }

    public function test_wrong_sku_and_wrong_row_can_be_removed(): void
    {
        $this->actingAs($this->userWithRole('ADMIN_GUDANG'));
        $this->makeSku('JSC-A-L');
        $this->makeSku('JSC-WRONG');
        $this->putStock('JSC-A-L', 'A1-01', 10);
        $this->putStock('JSC-A-L', 'A1-04', 1);
        $this->putStock('JSC-WRONG', 'A1-02', 3);

        $opname = $this->opnameFor(['JSC-A-L', 'JSC-WRONG']);
        $this->post(route('gudang.opname.remove-sku', $opname->id), ['sku' => 'JSC-WRONG'])->assertSessionHas('success');
        $this->assertSame(['JSC-A-L'], $opname->fresh()->skus);
        $this->assertSame(2, $opname->items()->count());

        // Produk terakhir tidak bisa dihapus (ganti atau batalkan opname-nya)
        $this->post(route('gudang.opname.remove-sku', $opname->id), ['sku' => 'JSC-A-L'])->assertSessionHas('error');

        // Baris salah lokasi dihapus satu per satu; baris terakhir ditolak
        $items = $opname->items()->orderBy('bin_code')->get();
        $this->delete(route('gudang.opname.remove-item', [$opname->id, $items[1]->id]))->assertSessionHas('success');
        $this->delete(route('gudang.opname.remove-item', [$opname->id, $items[0]->id]))->assertSessionHas('error');
        $this->assertSame(1, $opname->items()->count());
        $this->assertDatabaseHas('audit_trails', ['action' => 'REMOVE_SKU']);
        $this->assertDatabaseHas('audit_trails', ['action' => 'REMOVE_ITEM']);
    }

    public function test_list_is_locked_after_submit_and_staff_cannot_remove_others_work(): void
    {
        $this->makeSku('JSC-A-L');
        $this->makeSku('JSC-B-L');
        $this->putStock('JSC-A-L', 'A1-01', 10);
        $this->putStock('JSC-B-L', 'A1-02', 2);

        $this->actingAs($this->userWithRole('ADMIN_GUDANG'));
        $opname = $this->opnameFor(['JSC-A-L', 'JSC-B-L']);

        // Staf lain boleh menambah yang terlupa, tapi tidak menghapus/mengganti pekerjaan orang lain
        $staff = $this->userWithRole('STAFF_GUDANG');
        $this->actingAs($staff)->post(route('gudang.opname.remove-sku', $opname->id), ['sku' => 'JSC-B-L'])->assertForbidden();
        $item = $opname->items()->first();
        $this->delete(route('gudang.opname.remove-item', [$opname->id, $item->id]))->assertForbidden();
        $this->get(route('gudang.opname.show', $opname->id))->assertOk()->assertDontSee('Hapus dari daftar');

        // Setelah dikirim untuk disetujui, daftar terkunci
        $this->post(route('gudang.opname.start', $opname->id));
        $this->post(route('gudang.opname.update', $opname->id), [
            'items' => $opname->items()->get()->map(fn ($i) => ['id' => $i->id, 'physical_qty' => $i->system_qty])->all(),
        ]);
        $this->post(route('gudang.opname.complete', $opname->id));
        $this->assertSame('SUBMITTED', $opname->fresh()->status);

        $this->actingAs($this->userWithRole('OWNER'));
        $this->makeSku('JSC-C-L');
        $this->post(route('gudang.opname.add-sku', $opname->id), ['sku' => 'JSC-C-L'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'sebelum opname dikirim'));
        $this->post(route('gudang.opname.remove-sku', $opname->id), ['sku' => 'JSC-B-L'])->assertSessionHas('error');
        $this->assertSame(2, StockOpnameItem::where('stock_opname_id', $opname->id)->count());
    }

    public function test_all_products_opname_has_no_sku_list_but_rows_can_be_removed(): void
    {
        $this->actingAs($this->userWithRole('SUPERVISOR'));
        $warehouse = $this->makeWarehouse();
        $this->makeSku('JSC-A-L');
        $this->makeSku('JSC-B-L');
        $this->putStock('JSC-A-L', 'A1-01', 10);
        $this->putStock('JSC-B-L', 'A1-02', 2);
        $this->post(route('gudang.opname.store'), ['warehouse_id' => $warehouse->id]);
        $opname = StockOpname::firstOrFail();

        $this->get(route('gudang.opname.show', $opname->id))->assertOk()->assertDontSee('Tambah produk');
        $this->post(route('gudang.opname.add-sku', $opname->id), ['sku' => 'JSC-B-L'])->assertSessionHas('error', fn ($m) => str_contains($m, 'semua produk'));

        $this->delete(route('gudang.opname.remove-item', [$opname->id, $opname->items()->first()->id]))->assertSessionHas('success');
        $this->assertSame(1, $opname->items()->count());
    }
}
