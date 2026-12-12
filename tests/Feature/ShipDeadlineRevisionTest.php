<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\SystemSetting;
use App\Services\DailyShipmentReport;
use App\Services\ShipDeadline;
use App\Services\WhatsApp;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Feature\Concerns\CreatesWarehouseData;
use Tests\TestCase;

/**
 * Revisi batas kirim: jam potong Senin–Jumat 17.00, Sabtu 15.00, Minggu libur;
 * laporan kiriman harian 16.45 (Sabtu 14.45); dan tanggal dari file BigSeller tidak lagi meleset.
 */
class ShipDeadlineRevisionTest extends TestCase
{
    use CreatesWarehouseData, RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function deadline(string $at): string
    {
        return ShipDeadline::forOrderedAt(Carbon::parse($at))->format('D Y-m-d');
    }

    /** Import file BigSeller lalu kembalikan view data preview */
    private function import(array $header, array $rows): \Illuminate\Testing\TestResponse
    {
        $sheet = new Spreadsheet();
        $sheet->getActiveSheet()->fromArray([$header, ...$rows], null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'bs') . '.xlsx';
        (new Xlsx($sheet))->save($path);

        return $this->post(route('gudang.outbound.import.preview'), [
            'file' => new UploadedFile($path, 'order.xlsx', null, null, true),
        ])->assertOk();
    }

    public function test_new_hours_are_set_by_the_update(): void
    {
        $this->assertSame(17, ShipDeadline::cutoffHour());
        $this->assertSame(15, ShipDeadline::saturdayCutoffHour());
        $this->assertFalse(ShipDeadline::shipsOnSunday());
        $this->assertSame('16:45', DailyShipmentReport::time());
        $this->assertSame('14:45', DailyShipmentReport::time(Carbon::parse('2026-12-12')));   // Sabtu
        $this->assertSame('16:45', DailyShipmentReport::time(Carbon::parse('2026-12-13')));   // Minggu ikut Senin–Jumat
    }

    public function test_cutoff_is_17_on_weekdays_15_on_saturday_and_sunday_is_skipped(): void
    {
        // Senin–Jumat: sebelum 17.00 hari itu, sesudahnya besok
        $this->assertSame('Thu 2026-12-10', $this->deadline('2026-12-10 16:59'));
        $this->assertSame('Fri 2026-12-11', $this->deadline('2026-12-10 17:00'));
        $this->assertSame('Fri 2026-12-11', $this->deadline('2026-12-11 16:30'));
        $this->assertSame('Sat 2026-12-12', $this->deadline('2026-12-11 17:30'));

        // Sabtu: sebelum 15.00 hari itu, sesudahnya Senin
        $this->assertSame('Sat 2026-12-12', $this->deadline('2026-12-12 14:59'));
        $this->assertSame('Mon 2026-12-14', $this->deadline('2026-12-12 15:00'));

        // Minggu: Senin, berapa pun jamnya
        $this->assertSame('Mon 2026-12-14', $this->deadline('2026-12-13 08:00'));
        $this->assertSame('Mon 2026-12-14', $this->deadline('2026-12-13 20:00'));

        // Jika gudang kirim di hari Minggu, Minggu memakai jam potong Senin–Jumat
        SystemSetting::set('ship_on_sunday', '1', 'ORDER');
        $this->assertSame('Sun 2026-12-13', $this->deadline('2026-12-12 15:00'));
        $this->assertSame('Sun 2026-12-13', $this->deadline('2026-12-13 16:59'));
    }

    public function test_marketplace_dates_are_read_day_first_and_never_guessed(): void
    {
        $parse = fn ($v) => ShipDeadline::parse($v)?->format('Y-m-d H:i');

        // Kasus meleset sebelumnya: "05/11/2026" terbaca 11 Mei (format Amerika)
        $this->assertSame('2026-11-05 14:00', $parse('05/11/2026 14:00'));
        $this->assertSame('2026-11-05 14:00', $parse('5-11-2026 14.00'));
        $this->assertSame('2026-10-19 00:34', $parse('19 Okt 2026 00:34'));
        $this->assertSame('2026-08-19 10:00', $parse('19 Agustus 2026 10:00'));
        $this->assertSame('2026-05-03 23:10', $parse('03 Mei 2026 23:10'));
        $this->assertSame('2026-12-08 21:00', $parse('Sel, 08 Des 2026 21:00'));   // nama hari di depan
        $this->assertSame('2026-12-08 21:00', $parse('2026-12-08 21:00:00'));
        $this->assertSame('2026-11-04 12:00', $parse('46330.5'));                  // angka tanggal Excel

        // Tidak terbaca → null, bukan tanggal tebakan
        $this->assertNull($parse('31/02/2026 10:00'));
        $this->assertNull($parse('besok pagi'));
        $this->assertNull($parse('2'));
    }

    public function test_import_uses_payment_time_and_reads_resaved_excel_dates(): void
    {
        Carbon::setTestNow('2026-11-02 09:00:00');   // Senin
        $staff = $this->userWithRole('STAFF_GUDANG');
        $this->makeSku('JER-GOTHIC-M');
        $this->putStock('JER-GOTHIC-M', 'A-01-01', 10);

        $response = $this->actingAs($staff)->import(
            ['Nomor Pesanan', 'SKU', 'Jumlah', 'Waktu Pesanan Dibuat', 'Waktu Pesanan Dibayar'],
            [
                // Dibuat Jumat malam, baru dibayar Senin pagi: batas kirim Senin, bukan Sabtu (dulu langsung "Terlambat")
                ['ORD-TRANSFER', 'JER-GOTHIC-M', '1', '30 Okt 2026 20:00', '02 Nov 2026 08:15'],
                // File yang dibuka & disimpan ulang di Excel: 31/10/2026 = 31 Oktober (Sabtu) sebelum 15.00
                ['ORD-EXCEL', 'JER-GOTHIC-M', '1', '31/10/2026 10:00', '31/10/2026 10:00'],
                // Sabtu setelah 15.00 → Senin
                ['ORD-SABTU', 'JER-GOTHIC-M', '1', '31 Okt 2026 16:00', '31 Okt 2026 16:00'],
                // Tanggal tidak terbaca: diberi peringatan di pratinjau
                ['ORD-ANEH', 'JER-GOTHIC-M', '1', 'kemarin', '--'],
            ],
        );
        $orders = collect($response->viewData('orders'))->keyBy('order_number');
        $this->assertSame('2026-11-02 23:59:59', $orders['ORD-TRANSFER']['deadline']);
        $this->assertContains('Waktu "kemarin" di file tidak terbaca, jadi batas kirim dihitung dari waktu import.', $orders['ORD-ANEH']['warnings']);
        $response->assertSee('Batas kirim:')->assertSee('Waktu &quot;kemarin&quot; di file tidak terbaca', false);

        $this->post(route('gudang.outbound.import.store'), ['token' => $response->viewData('token')])
            ->assertRedirect(route('gudang.outbound'));

        $shipBy = fn ($number) => Order::where('order_number', $number)->first()->ship_by->toDateString();
        $this->assertSame('2026-11-02', $shipBy('ORD-TRANSFER'));
        $this->assertSame(ShipDeadline::TODAY, Order::where('order_number', 'ORD-TRANSFER')->first()->shipStatus());
        $this->assertSame('2026-10-31', $shipBy('ORD-EXCEL'));
        $this->assertSame('2026-11-02', $shipBy('ORD-SABTU'));
        $this->assertSame('2026-11-02', $shipBy('ORD-ANEH'));   // dari waktu import (Senin 09:00)
        $this->assertStringContainsString('Dibayar: 02 Nov 2026 08:15', Order::where('order_number', 'ORD-TRANSFER')->value('notes'));
    }

    public function test_wrong_deadlines_of_open_imported_orders_can_be_recalculated(): void
    {
        Carbon::setTestNow('2026-11-02 09:00:00');
        $wrong = Order::create([
            'order_number' => 'ORD-LAMA', 'customer_name' => 'A', 'status' => 'CONFIRMED',
            'notes' => "Import BigSeller (Shopee Jersic)\nDipesan: 05/11/2026 14:00",
            'ship_by' => Carbon::parse('2026-05-11 23:59:59'),   // terbaca 11 Mei
        ]);
        $sent = Order::create([
            'order_number' => 'ORD-KIRIM', 'customer_name' => 'B', 'status' => 'SHIPPED',
            'notes' => "Import BigSeller\nDipesan: 05/11/2026 14:00", 'ship_by' => Carbon::parse('2026-05-11 23:59:59'),
        ]);
        $manual = Order::create(['order_number' => 'ORD-MANUAL', 'customer_name' => 'C', 'status' => 'CONFIRMED', 'ship_by' => Carbon::parse('2026-11-01 23:59:59')]);

        $this->artisan('wms:hitung-ulang-batas-kirim', ['--coba' => true])->expectsOutputToContain('1 batas kirim akan diubah');
        $this->assertSame('2026-05-11', $wrong->fresh()->ship_by->toDateString());

        $this->artisan('wms:hitung-ulang-batas-kirim')->expectsOutputToContain('1 batas kirim diperbaiki');
        $this->assertSame('2026-11-05 23:59:59', $wrong->fresh()->ship_by->toDateTimeString());
        $this->assertSame('2026-05-11', $sent->fresh()->ship_by->toDateString());      // sudah dikirim: dibiarkan
        $this->assertSame('2026-11-01', $manual->fresh()->ship_by->toDateString());    // bukan import: dibiarkan
    }

    public function test_owner_sets_saturday_hours_and_sunday_in_settings(): void
    {
        Carbon::setTestNow('2026-12-12 10:00:00');   // Sabtu
        $this->actingAs($this->userWithRole('OWNER'))->get(route('settings.index'))->assertOk()
            ->assertSee('Jam potong Sabtu')->assertSee('Jam kirim Sabtu')->assertSee('Gudang juga mengirim di hari Minggu');

        $this->put(route('settings.update'), [
            'company_name' => 'JERSIC.ID', 'low_stock_threshold' => 0,
            'ship_cutoff_hour' => 16, 'ship_cutoff_hour_saturday' => 13, 'ship_grace_days' => 0, 'ship_on_sunday' => '1',
        ])->assertSessionHas('success');
        $this->assertSame(16, ShipDeadline::cutoffHour());
        $this->assertSame(13, ShipDeadline::cutoffHour(now()));
        $this->assertTrue(ShipDeadline::shipsOnSunday());

        $this->put(route('settings.update'), ['company_name' => 'JERSIC.ID', 'low_stock_threshold' => 0, 'ship_cutoff_hour' => 16])
            ->assertSessionHas('success');
        $this->assertFalse(ShipDeadline::shipsOnSunday());

        $this->put(route('settings.daily-report'), [
            'daily_report_enabled' => '1', 'daily_report_time' => '16:30', 'daily_report_time_saturday' => '14:00',
            'daily_report_targets' => '081234567890',
        ])->assertSessionHas('success');
        $this->assertSame('16:30', DailyShipmentReport::time());
        $this->assertSame('14:00', DailyShipmentReport::time(now()));
        $this->put(route('settings.daily-report'), ['daily_report_time' => '16:30', 'daily_report_time_saturday' => '25:00'])
            ->assertSessionHasErrors('daily_report_time_saturday');
    }

    public function test_daily_report_goes_out_at_1645_on_weekdays_and_1445_on_saturday(): void
    {
        WhatsApp::generateToken();
        DailyShipmentReport::save(true, '16:45', '081234567890', '14:45');

        Carbon::setTestNow('2026-12-11 16:44:00');   // Jumat
        $this->assertFalse(DailyShipmentReport::due());
        Carbon::setTestNow('2026-12-11 16:45:00');
        $this->assertTrue(DailyShipmentReport::due());

        Carbon::setTestNow('2026-12-12 14:44:00');   // Sabtu
        $this->assertFalse(DailyShipmentReport::due());
        Carbon::setTestNow('2026-12-12 14:45:00');
        $this->assertTrue(DailyShipmentReport::due());
    }
}
