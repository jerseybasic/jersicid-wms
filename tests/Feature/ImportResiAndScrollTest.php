<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\PackingSession;
use App\Models\PickingSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Feature\Concerns\CreatesWarehouseData;
use Tests\TestCase;

/**
 * Resi dari BigSeller terisi otomatis (juga saat import ulang pesanan lama yang resinya belum ada),
 * dan halaman picking/packing tidak kembali ke atas setelah ceklis/ketuk +1.
 */
class ImportResiAndScrollTest extends TestCase
{
    use CreatesWarehouseData, RefreshDatabase;

    private const HEADER = ['Nomor Pesanan', 'Status Pesanan', 'Marketplace', 'Nama Penerima', 'SKU', 'Jumlah', 'Harga Satuan', 'Jasa Kirim yang Dipilih Pembeli', 'Nomor Resi'];

    private function upload(array $rows, array $header = self::HEADER): UploadedFile
    {
        $sheet = new Spreadsheet();
        $sheet->getActiveSheet()->fromArray([$header, ...$rows], null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'bs') . '.xlsx';
        (new Xlsx($sheet))->save($path);

        return new UploadedFile($path, 'Order.xlsx', null, null, true);
    }

    private function row(string $order, string $resi, string $sku = 'JER-A-M', string $qty = '1'): array
    {
        return [$order, 'Menunggu Dicetak', 'Shopee', 'Budi', $sku, $qty, '150000', 'SPX Standard', $resi];
    }

    private function import(array $rows, array $header = self::HEADER, bool $confirm = true)
    {
        $preview = $this->post(route('gudang.outbound.import.preview'), ['file' => $this->upload($rows, $header)])->assertOk();

        return [$preview, $this->post(route('gudang.outbound.import.store'), array_filter([
            'token' => $preview->viewData('token'),
            'confirm_now' => $confirm ? '1' : null,
        ]))];
    }

    public function test_new_order_gets_resi_from_file(): void
    {
        $this->makeSku('JER-A-M');
        $this->putStock('JER-A-M', 'A-01-01', 5);
        $this->actingAs($this->userWithRole('STAFF_GUDANG'));

        // Nama kolom lain di ekspor BigSeller tetap terbaca, spasi di resi dibuang
        $header = self::HEADER;
        $header[8] = 'No. Resi';
        $this->import([$this->row('ORD1', 'spx 0001')], $header);

        $this->assertSame('SPX0001', Order::where('order_number', 'ORD1')->value('tracking_number'));
    }

    public function test_reimport_fills_missing_resi_without_ticking_anything(): void
    {
        $this->makeSku('JER-A-M');
        $this->putStock('JER-A-M', 'A-01-01', 5);
        $staff = $this->userWithRole('STAFF_GUDANG');
        $this->actingAs($staff);

        // Saat pertama diimpor, BigSeller belum mengeluarkan resi
        $this->import([$this->row('ORD1', '--'), $this->row('ORD2', '--')]);
        $order = Order::where('order_number', 'ORD1')->firstOrFail();
        $this->assertNull($order->tracking_number);

        // Order sudah sampai packing
        $this->post(route('gudang.picking.store'), ['order_id' => $order->id]);
        $picking = PickingSession::with('items')->where('order_id', $order->id)->firstOrFail();
        $this->post(route('gudang.picking.start', $picking->id));
        $this->postJson(route('gudang.picking.tap', [$picking->id, $picking->items->first()->id]), ['delta' => 1])->assertJson(['ok' => true]);
        $this->post(route('gudang.packing.store'), ['order_id' => $order->id]);
        $packing = PackingSession::where('order_id', $order->id)->firstOrFail();

        // Import ulang file yang sudah ada resinya: resi langsung terisi
        [$preview, $store] = $this->import([$this->row('ORD1', 'SPX111'), $this->row('ORD2', 'SPX222')]);
        $preview->assertSee('Resi diisi otomatis')->assertSee('Isi 2 resi')->assertDontSee('Sudah pernah diimpor');
        $store->assertRedirect(route('gudang.outbound'))
            ->assertSessionHas('success', '2 resi diisi otomatis (ORD1, ORD2).');

        $this->assertSame('SPX111', $order->fresh()->tracking_number);
        $this->assertSame('SPX111', $packing->fresh()->tracking_number);
        $this->assertSame('SPX222', Order::where('order_number', 'ORD2')->value('tracking_number'));
        $this->assertDatabaseHas('audit_trails', ['module' => 'OUTBOUND', 'action' => 'SET_RESI']);

        // Layar packing tidak lagi meminta scan resi
        $this->get(route('gudang.packing.show', $packing->id))->assertOk()
            ->assertSee('SPX111')->assertDontSee('Scan barcode resi di label BigSeller, atau ketik nomor resinya');
    }

    public function test_existing_resi_is_not_overwritten_and_duplicate_resi_is_not_filled(): void
    {
        $this->makeSku('JER-A-M');
        $this->putStock('JER-A-M', 'A-01-01', 5);
        $this->actingAs($this->userWithRole('ADMIN_GUDANG'));

        $this->import([$this->row('ORD1', 'SPX111'), $this->row('ORD2', '--')]);

        [$preview, $store] = $this->import([$this->row('ORD1', 'SPX999'), $this->row('ORD2', 'SPX111')]);
        $preview->assertSee('berbeda dengan resi di WMS')
            ->assertSee('Resi SPX111 sudah dipakai order ORD1');
        $store->assertSessionHas('error');

        $this->assertSame('SPX111', Order::where('order_number', 'ORD1')->value('tracking_number'));
        $this->assertNull(Order::where('order_number', 'ORD2')->value('tracking_number'));
    }

    public function test_resi_filled_for_changed_order_but_not_for_shipped_order(): void
    {
        $this->makeSku('JER-A-M');
        $this->makeSku('JER-B-M');
        $this->putStock('JER-A-M', 'A-01-01', 5);
        $this->putStock('JER-B-M', 'A-01-02', 5);
        $this->actingAs($this->userWithRole('ADMIN_GUDANG'));

        $this->import([$this->row('ORD1', '--'), $this->row('ORD2', '--')]);
        Order::where('order_number', 'ORD2')->update(['status' => 'SHIPPED']);

        // ORD1 itemnya berubah (belum dicentang): resinya tetap diisi. ORD2 sudah dikirim: tidak diubah.
        [$preview, $store] = $this->import([$this->row('ORD1', 'SPX111', 'JER-B-M'), $this->row('ORD2', 'SPX222')]);
        $preview->assertSee('Resi SPX111 diisi otomatis.');
        $store->assertSessionHas('success', '1 resi diisi otomatis (ORD1). 2 pesanan dilewati.');

        $this->assertSame('SPX111', Order::where('order_number', 'ORD1')->value('tracking_number'));
        $this->assertNull(Order::where('order_number', 'ORD2')->value('tracking_number'));
    }

    public function test_picking_and_packing_pages_keep_scroll_position(): void
    {
        $this->makeSku('JER-A-M');
        $this->putStock('JER-A-M', 'A-01-01', 5);
        $this->actingAs($this->userWithRole('ADMIN_GUDANG'));
        $this->import([$this->row('ORD1', 'SPX111', 'JER-A-M', '2')]);
        $order = Order::firstOrFail();

        $this->post(route('gudang.picking.store'), ['order_id' => $order->id]);
        $picking = PickingSession::with('items')->where('order_id', $order->id)->firstOrFail();
        $this->post(route('gudang.picking.start', $picking->id));

        // Sedang picking: posisi gulir dijaga, dan ketuk +1 tidak memindahkan layar ke kotak scan
        $this->get(route('gudang.picking.show', $picking->id))->assertOk()
            ->assertSee('data-keep-scroll', false)
            ->assertSee('preventScroll: true', false)
            ->assertSee("sessionStorage.setItem(key, JSON.stringify({ path: location.pathname", false);

        $item = $picking->items->first();
        $this->postJson(route('gudang.picking.tap', [$picking->id, $item->id]), ['delta' => 1])->assertJson(['ok' => true]);
        $this->postJson(route('gudang.picking.tap', [$picking->id, $item->id]), ['delta' => 1])->assertJson(['ok' => true]);

        // Selesai: mulai dari atas supaya tombol langkah berikutnya terlihat
        $this->get(route('gudang.picking.show', $picking->id))->assertDontSee('data-keep-scroll hidden', false);

        $this->post(route('gudang.packing.store'), ['order_id' => $order->id]);
        $packing = PackingSession::where('order_id', $order->id)->firstOrFail();
        $this->post(route('gudang.packing.start', $packing->id));
        $this->get(route('gudang.packing.show', $packing->id))->assertOk()->assertSee('data-keep-scroll hidden', false);
    }
}
