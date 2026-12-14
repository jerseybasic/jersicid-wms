<?php

namespace Tests\Feature;

use App\Models\MissingStockReport;
use App\Models\Order;
use App\Models\PackingBatch;
use App\Models\PackingSession;
use App\Models\PickingBatch;
use App\Models\PickingSession;
use App\Models\WarehouseRack;
use App\Services\BigSellerOrderImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Feature\Concerns\CreatesWarehouseData;
use Tests\TestCase;

/**
 * Barang kurang padahal stok di sistem masih ada: order bisa ditunda dari layar packing (satu order
 * maupun gabungan) tanpa menahan keranjang lain. Resi dari BigSeller dipakai langsung di packing
 * gabungan; input manual hanya untuk keranjang yang resinya memang kosong.
 */
class ShortStockAndBatchResiTest extends TestCase
{
    use CreatesWarehouseData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        WarehouseRack::create(['code' => 'A']);
        WarehouseRack::create(['code' => 'B']);
        $this->makeSku('JSC-A-L');
        $this->makeSku('JSC-B-L');
        $this->putStock('JSC-A-L', 'A-01-01', 5);
        $this->putStock('JSC-B-L', 'B-01-01', 5);
    }

    private function pendingOrder(string $customer, array $items, ?string $resi = null): Order
    {
        $this->travel(1)->minutes();
        $this->post(route('gudang.outbound.store'), [
            'customer_name' => $customer,
            'shipping_address' => 'Bandung',
            'courier' => 'JNE',
            'items' => collect($items)->map(fn ($qty, $sku) => ['sku' => $sku, 'qty' => $qty])->values()->all(),
        ]);

        $order = Order::latest()->firstOrFail();
        $resi && $order->update(['tracking_number' => $resi]);

        return $order;
    }

    /** Dua order dipicking gabungan sampai lengkap, lalu dikemas gabungan */
    private function packingBatch(): array
    {
        $ani = $this->pendingOrder('Ani', ['JSC-A-L' => 2], 'RESI-ANI');
        $budi = $this->pendingOrder('Budi', ['JSC-B-L' => 1]);
        $this->post(route('gudang.outbound.bulk-pick'), ['ids' => [$ani->id, $budi->id]]);
        $picking = PickingBatch::firstOrFail();
        foreach (['JSC-A-L', 'JSC-A-L', 'JSC-B-L'] as $sku) {
            $this->postJson(route('gudang.picking-batch.scan', $picking), ['code' => $sku])->assertOk();
        }
        $this->post(route('gudang.packing-batch.from-picking', $picking));

        return [PackingBatch::firstOrFail(), $ani, $budi];
    }

    public function test_short_basket_is_put_on_hold_from_batch_packing_and_other_baskets_still_ship(): void
    {
        $this->actingAs($this->userWithRole('STAFF_GUDANG'));
        [$batch, $ani, $budi] = $this->packingBatch();
        $aniPacking = PackingSession::with('items')->where('order_id', $ani->id)->firstOrFail();
        $this->assertSame(3, $this->stockQty('JSC-A-L', 'A-01-01'));

        // Kartu keranjang menawarkan "stok habis" untuk barang yang belum dikemas
        $this->get(route('gudang.packing-batch.show', $batch))->assertOk()
            ->assertSee('Barang kurang, stok di rak juga habis?')->assertSee('JSC-A-L habis');

        // Keranjang Ani kurang 1 pcs dan rak A juga kosong, tidak ada rak lain
        $this->post(route('gudang.packing.problem', [$aniPacking->id, $aniPacking->items->first()->id]), ['reason' => 'HABIS', 'from_batch' => '1'])
            ->assertRedirect(route('gudang.packing-batch.show', $batch))
            ->assertSessionHas('success', fn ($m) => str_contains($m, "Order {$ani->order_number} ditunda (Menunggu stok)"));

        $ani->refresh();
        $this->assertSame('PENDING', $ani->status);
        $this->assertTrue($ani->isWaitingStock());
        $this->assertNull(PackingSession::find($aniPacking->id));
        $this->assertNull(PickingSession::where('order_id', $ani->id)->first());
        // Stok rak ditahan sampai dicek supervisor, jadi order ini tidak langsung dijatah lagi
        $this->assertSame(1, MissingStockReport::pending()->where('sku', 'JSC-A-L')->where('bin_code', 'A-01-01')->count());
        $this->assertSame('IN_PROGRESS', $batch->fresh()->status);

        // Keranjang Budi tetap dikemas sampai packing gabungan selesai
        $budiPacking = PackingSession::with('items')->where('order_id', $budi->id)->firstOrFail();
        $this->postJson(route('gudang.packing-batch.scan', $batch), ['code' => 'JSC-B-L'])->assertOk()
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'selesai dikemas'));
        $this->assertSame('READY_TO_SHIP', $budi->fresh()->status);
        $this->assertSame('COMPLETED', $batch->fresh()->status);
        $this->assertSame('COMPLETED', $budiPacking->fresh()->status);
        $this->get(route('gudang.packing-batch.show', $batch))->assertSee('Cetak 1 label');
    }

    public function test_short_item_at_single_packing_goes_to_another_rack_when_one_has_stock(): void
    {
        $this->putStock('JSC-A-L', 'A-02-01', 4);
        $this->actingAs($this->userWithRole('STAFF_GUDANG'));
        $order = $this->pendingOrder('Ani', ['JSC-A-L' => 2], 'RESI-ANI');
        $this->patch(route('gudang.outbound.update-status', $order->id), ['status' => 'CONFIRMED']);
        $this->post(route('gudang.picking.store'), ['order_id' => $order->id]);
        $picking = PickingSession::with('items')->where('order_id', $order->id)->firstOrFail();
        $this->post(route('gudang.picking.start', $picking->id));
        $bin = $picking->items->first()->bin_code;
        $other = $bin === 'A-01-01' ? 'A-02-01' : 'A-01-01';
        for ($i = 0; $i < 2; $i++) {
            $this->postJson(route('gudang.picking.tap', [$picking->id, $picking->items->first()->id]), ['delta' => 1])->assertOk();
        }
        $this->post(route('gudang.packing.store'), ['order_id' => $order->id]);
        $packing = PackingSession::with('items')->where('order_id', $order->id)->firstOrFail();
        $this->get(route('gudang.packing.show', $packing->id))->assertSee('Stok fisik habis, tunda order');

        $this->post(route('gudang.packing.problem', [$packing->id, $packing->items->first()->id]), ['reason' => 'HABIS'])
            ->assertRedirect(route('gudang.packing.show', $packing->id))
            ->assertSessionHas('success', fn ($m) => str_contains($m, "rak {$other}") && str_contains($m, 'lanjutkan packing'));

        // Rak lain masih ada stoknya: order menunggu pengganti, tidak ditunda
        $this->assertSame('PICKING', $order->fresh()->status);
        $this->assertFalse($order->fresh()->isWaitingStock());
        $this->assertTrue($picking->fresh('items')->items->contains(fn ($item) => $item->bin_code === $other && $item->qty_picked < $item->qty_ordered));
        $this->assertSame(1, MissingStockReport::pending()->where('bin_code', $bin)->count());
    }

    public function test_basket_without_resi_gets_it_on_the_batch_screen_and_basket_with_resi_does_not_ask(): void
    {
        $this->actingAs($this->userWithRole('STAFF_GUDANG'));
        [$batch, $ani, $budi] = $this->packingBatch();
        $aniPacking = PackingSession::where('order_id', $ani->id)->firstOrFail();
        $budiPacking = PackingSession::where('order_id', $budi->id)->firstOrFail();

        // Resi Ani dari import langsung tampil; hanya keranjang Budi yang punya kolom resi
        $page = $this->get(route('gudang.packing-batch.show', $batch))->assertOk()
            ->assertSee('RESI-ANI')->assertSee('1 keranjang belum punya resi')->assertSee('Isi resi dari file');
        $this->assertStringContainsString(route('gudang.packing.resi', $budiPacking->id), $page->getContent());
        $this->assertStringNotContainsString(route('gudang.packing.resi', $aniPacking->id), $page->getContent());

        // Scan resi di kartu keranjang: tersimpan dan tetap di layar packing gabungan
        $this->from(route('gudang.packing-batch.show', $batch))
            ->post(route('gudang.packing.resi', $budiPacking->id), ['tracking_number' => 'spx 777', 'expect_empty' => '1'])
            ->assertRedirect(route('gudang.packing-batch.show', $batch));
        $this->assertSame('SPX777', $budi->fresh()->tracking_number);
        $this->get(route('gudang.packing-batch.show', $batch))->assertDontSee('belum punya resi');
    }

    private function bigSellerFile(array $rows, string $resiColumn = 'Nomor Resi'): UploadedFile
    {
        $sheet = new Spreadsheet();
        $sheet->getActiveSheet()->fromArray([['Nomor Pesanan', 'Status Pesanan', 'Nama Penerima', 'SKU', 'Jumlah', $resiColumn], ...$rows], null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'bs') . '.xlsx';
        (new Xlsx($sheet))->save($path);

        return new UploadedFile($path, 'Order.xlsx', null, null, true);
    }

    public function test_resi_file_upload_on_batch_screen_fills_only_empty_resi(): void
    {
        $this->actingAs($this->userWithRole('STAFF_GUDANG'));
        [$batch, $ani, $budi] = $this->packingBatch();
        $back = route('gudang.packing-batch.show', $batch);

        $file = $this->bigSellerFile([
            [$ani->order_number, 'Menunggu Dicetak', 'Ani', 'JSC-A-L', '2', 'RESI-LAIN'],
            [$budi->order_number, 'Menunggu Dicetak', 'Budi', 'JSC-B-L', '1', 'JX 123'],
        ]);
        $this->from($back)->post(route('gudang.outbound.import.resi'), ['file' => $file])
            ->assertRedirect($back)
            ->assertSessionHas('success', "1 resi diisi otomatis dari file ({$budi->order_number}).");

        $this->assertSame('RESI-ANI', $ani->fresh()->tracking_number);
        $this->assertSame('JX123', $budi->fresh()->tracking_number);
        $this->assertSame('JX123', PackingSession::where('order_id', $budi->id)->value('tracking_number'));
        // Item dan status order tidak diubah oleh isi resi
        $this->assertSame('PACKING', $budi->fresh()->status);

        // File tanpa resi baru
        $this->from($back)->post(route('gudang.outbound.import.resi'), ['file' => $this->bigSellerFile([[$budi->order_number, 'x', 'Budi', 'JSC-B-L', '1', '--']])])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Tidak ada resi yang diisi'));
    }

    public function test_import_preview_warns_when_new_orders_have_no_resi_yet(): void
    {
        $this->actingAs($this->userWithRole('STAFF_GUDANG'));
        $file = $this->bigSellerFile([
            ['587758254203176795', 'Menunggu Diproses', 'Ani', 'JSC-A-L', '1', ''],
            ['261214TJ2DX623', 'Menunggu Diproses', 'Budi', 'JSC-B-L', '1', ''],
        ]);
        $this->post(route('gudang.outbound.import.preview'), ['file' => $file])->assertOk()
            ->assertSee('Semua pesanan baru di file ini belum punya resi.')->assertSee('Menunggu Dicetak');

        $withResi = $this->bigSellerFile([['261214TJ2DX624', 'Menunggu Dicetak', 'Citra', 'JSC-A-L', '1', 'SPXID0001']]);
        $this->post(route('gudang.outbound.import.preview'), ['file' => $withResi])->assertOk()->assertDontSee('belum punya resi');
    }

    public function test_resi_column_with_another_name_is_still_read(): void
    {
        $this->assertSame(['Nomor Resi'], BigSellerOrderImport::trackingColumns(['Nomor Pesanan', 'Nomor Resi', 'Waktu Pesanan Dibuat']));
        $this->assertSame(['Nomor Resi Pengiriman', 'Tracking No.'], BigSellerOrderImport::trackingColumns(['Nomor Pesanan', 'Nomor Resi Pengiriman', 'Tracking No.', 'Status Pelacakan', 'Waktu Resi Dibuat', 'Ongkos Kirim']));

        $this->actingAs($this->userWithRole('STAFF_GUDANG'));
        $order = $this->pendingOrder('Ani', ['JSC-A-L' => 1]);
        $this->post(route('gudang.outbound.import.resi'), ['file' => $this->bigSellerFile([[$order->order_number, 'x', 'Ani', 'JSC-A-L', '1', 'SPX999']], 'Nomor Resi Pengiriman')])
            ->assertSessionHas('success');
        $this->assertSame('SPX999', $order->fresh()->tracking_number);
    }
}
