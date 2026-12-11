<?php

namespace Tests\Feature;

use App\Models\AuditTrail;
use App\Models\CourierHandover;
use App\Models\CourierHandoverItem;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesWarehouseData;
use Tests\TestCase;

/**
 * Serah terima: tandai paket sudah di-scan secara massal (semua, terpilih, sisa) tanpa scan resi.
 */
class HandoverBulkMarkTest extends TestCase
{
    use CreatesWarehouseData, RefreshDatabase;

    private function readyOrder(string $number, ?string $courier, ?string $resi, string $status = 'READY_TO_SHIP'): Order
    {
        $order = Order::create([
            'order_number' => $number,
            'customer_name' => 'Pembeli ' . $number,
            'shipping_address' => 'Bandung',
            'courier' => $courier,
            'tracking_number' => $resi,
            'status' => $status,
            'packed_at' => now(),
        ]);
        OrderItem::create(['order_id' => $order->id, 'sku' => 'JSC-A-L', 'qty_ordered' => 1, 'qty_picked' => 1, 'qty_packed' => 1, 'price' => 1000]);

        return $order;
    }

    /** 3 paket SPX beresi, 1 SPX tanpa resi, 1 JNE; serah terima SPX dibuka */
    private function setUpSpx(): array
    {
        $this->makeSku('JSC-A-L');
        $this->actingAs($this->userWithRole('STAFF_GUDANG'));
        $orders = [
            'a' => $this->readyOrder('SP-1', 'SPX Standard', 'SPXID001'),
            'b' => $this->readyOrder('SP-2', 'SPX Standard', 'SPXID002'),
            'c' => $this->readyOrder('SP-3', 'SPX Instant', 'SPXID003'),
            'noResi' => $this->readyOrder('SP-4', 'SPX Standard', null),
            'jne' => $this->readyOrder('TK-1', 'JNE REG', 'JNE001'),
        ];
        $this->post(route('gudang.handover.store'), ['courier' => 'SPX']);

        return [CourierHandover::firstOrFail(), $orders];
    }

    private function listed(CourierHandover $handover): array
    {
        return $handover->items()->orderBy('id')->get()
            ->mapWithKeys(fn ($item) => [Order::find($item->order_id)->order_number => $item->is_manual])->sortKeys()->all();
    }

    public function test_mark_all_adds_every_parcel_with_resi_as_manual_and_logs_it(): void
    {
        [$handover, $o] = $this->setUpSpx();

        $this->get(route('gudang.handover.show', $handover))->assertOk()
            ->assertSee('Tandai Semua Sudah Scan')->assertSee('Tandai Terpilih')->assertSee('Tandai Sisa yang Belum Discan');

        $this->from(route('gudang.handover.show', $handover))
            ->post(route('gudang.handover.mark', $handover), ['mode' => 'all'])
            ->assertRedirect(route('gudang.handover.show', $handover))
            ->assertSessionHas('success', '3 paket ditandai sudah di-scan (manual). Total 3 paket di daftar.');

        // Paket tanpa resi dan paket kurir lain tidak ikut
        $this->assertSame(['SP-1' => true, 'SP-2' => true, 'SP-3' => true], $this->listed($handover));

        $log = AuditTrail::where('action', 'TANDAI_SCAN_MANUAL')->sole();
        $this->assertSame('EKSPEDISI', $log->module);
        $values = json_decode($log->new_values, true);
        $this->assertSame('Tandai semua sudah scan', $values['cara']);
        $this->assertSame(3, $values['jumlah']);
        $this->assertSame(['SP-1' => 'SPXID001', 'SP-2' => 'SPXID002', 'SP-3' => 'SPXID003'], $values['orders']);

        $this->get(route('gudang.handover.show', $handover))->assertSee('ditandai manual');

        // Tidak ada sisa: tombol berikutnya tidak menambah apa pun
        $this->post(route('gudang.handover.mark', $handover), ['mode' => 'rest'])
            ->assertSessionHas('error', 'Tidak ada paket yang perlu ditandai.');
        $this->assertSame(1, AuditTrail::where('action', 'TANDAI_SCAN_MANUAL')->count());
    }

    public function test_mark_selected_skips_scanned_parcels_and_other_couriers(): void
    {
        [$handover, $o] = $this->setUpSpx();
        $this->postJson(route('gudang.handover.scan', $handover), ['code' => 'SPXID001'])
            ->assertOk()->assertJsonPath('order_id', $o['a']->id);

        // SP-1 sudah di-scan (terkunci), SP-4 tanpa resi, TK-1 kurir lain: hanya SP-2 yang ditandai
        $this->post(route('gudang.handover.mark', $handover), [
            'mode' => 'selected',
            'orders' => [$o['a']->id, $o['b']->id, $o['noResi']->id, $o['jne']->id],
        ])->assertSessionHas('success', '1 paket ditandai sudah di-scan (manual). Total 2 paket di daftar.');

        $this->assertSame(['SP-1' => false, 'SP-2' => true], $this->listed($handover));
        $this->assertSame(['SP-2' => 'SPXID002'], json_decode(AuditTrail::where('action', 'TANDAI_SCAN_MANUAL')->sole()->new_values, true)['orders']);

        $this->post(route('gudang.handover.mark', $handover), ['mode' => 'selected'])->assertSessionHasErrors('orders');
        $this->post(route('gudang.handover.mark', $handover), ['mode' => 'selected', 'orders' => [$o['a']->id]])
            ->assertSessionHas('error', 'Paket yang dicentang sudah di-scan atau belum punya resi.');
    }

    public function test_mark_rest_then_finish_records_which_parcels_were_not_scanned(): void
    {
        [$handover, $o] = $this->setUpSpx();
        $this->postJson(route('gudang.handover.scan', $handover), ['code' => 'SPXID002'])->assertOk();

        $this->post(route('gudang.handover.mark', $handover), ['mode' => 'rest'])
            ->assertSessionHas('success', '2 paket ditandai sudah di-scan (manual). Total 3 paket di daftar.');
        $this->assertSame(['SP-1' => true, 'SP-2' => false, 'SP-3' => true], $this->listed($handover));
        $this->assertSame('Tandai sisa yang belum di-scan', json_decode(AuditTrail::where('action', 'TANDAI_SCAN_MANUAL')->sole()->new_values, true)['cara']);

        $this->post(route('gudang.handover.finish', $handover), ['method' => 'PICKUP'])->assertRedirect(route('gudang.handover.print', $handover));
        $this->assertSame('SHIPPED', $o['a']->fresh()->status);
        $this->assertSame('READY_TO_SHIP', $o['noResi']->fresh()->status);

        $values = json_decode(AuditTrail::where('action', 'HANDOVER')->sole()->new_values, true);
        $this->assertEqualsCanonicalizing(['SP-1', 'SP-3'], $values['tanpa_scan']);

        // Serah terima yang sudah selesai tidak bisa ditandai lagi
        $this->post(route('gudang.handover.mark', $handover), ['mode' => 'all'])->assertSessionHas('error', 'Serah terima ini sudah selesai.');
    }

    public function test_removed_manual_parcel_can_be_marked_again_and_guests_are_refused(): void
    {
        [$handover, $o] = $this->setUpSpx();
        $this->post(route('gudang.handover.mark', $handover), ['mode' => 'selected', 'orders' => [$o['b']->id]]);
        $this->delete(route('gudang.handover.remove', [$handover, $o['b']]));
        $this->assertSame(0, CourierHandoverItem::count());

        $this->post(route('gudang.handover.mark', $handover), ['mode' => 'selected', 'orders' => [$o['b']->id]])
            ->assertSessionHas('success');
        $this->assertSame(['SP-2' => true], $this->listed($handover));

        // Hak akses sama dengan halaman serah terima (semua role gudang); tanpa login ditolak
        auth()->logout();
        $this->post(route('gudang.handover.mark', $handover), ['mode' => 'all'])->assertRedirect(route('login'));
        $this->assertSame(1, CourierHandoverItem::count());
    }
}
