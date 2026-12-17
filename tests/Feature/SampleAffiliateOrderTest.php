<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Services\BigSellerOrderImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Feature\Concerns\CreatesWarehouseData;
use Tests\TestCase;

/**
 * Pesanan sample untuk affiliate dari BigSeller diberi tanda "Sample Affiliate",
 * terpisah dari pesanan customer biasa, dan bisa difilter di daftar order.
 */
class SampleAffiliateOrderTest extends TestCase
{
    use CreatesWarehouseData, RefreshDatabase;

    private const HEADER = [
        'Nomor Pesanan', 'Jenis Pesanan', 'Penandaan Pesanan', 'Status Pesanan', 'Marketplace', 'Toko Marketplace',
        'Nama Penerima', 'Alamat Lengkap', 'SKU', 'Jumlah', 'Harga Satuan', 'Total Pesanan', 'Nomor Resi',
        'Pesan dari Pembeli', 'Catatan Penjual',
    ];

    private function row(string $order, array $override = []): array
    {
        return array_values(array_merge(array_fill_keys(self::HEADER, '--'), [
            'Nomor Pesanan' => $order,
            'Status Pesanan' => 'Menunggu Dicetak',
            'Marketplace' => 'TikTok',
            'Toko Marketplace' => 'Jersic.id',
            'Nama Penerima' => 'G***n',
            'Alamat Lengkap' => 'Kab. Barito Selatan',
            'SKU' => 'JER-A-M',
            'Jumlah' => '1',
            'Harga Satuan' => '87327',
            'Total Pesanan' => '87327',
            'Nomor Resi' => 'JT' . $order,
            'Penandaan Pesanan' => '',
            'Pesan dari Pembeli' => '',
            'Catatan Penjual' => '',
        ], $override));
    }

    private function import(array $rows)
    {
        $sheet = new Spreadsheet();
        $sheet->getActiveSheet()->fromArray([self::HEADER, ...$rows], null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'bs') . '.xlsx';
        (new Xlsx($sheet))->save($path);

        $preview = $this->post(route('gudang.outbound.import.preview'), [
            'file' => new UploadedFile($path, 'Order.xlsx', null, null, true),
        ])->assertOk();
        $this->post(route('gudang.outbound.import.store'), ['token' => $preview->viewData('token')]);

        return $preview;
    }

    public function test_sample_orders_are_marked_and_customers_stay_plain(): void
    {
        $this->makeSku('JER-A-M');
        $this->putStock('JER-A-M', 'A-01-01', 10);
        $this->actingAs($this->userWithRole('STAFF_GUDANG'));

        $preview = $this->import([
            $this->row('CUST1'),
            $this->row('SMP1', ['Jenis Pesanan' => 'Pesanan Sampel']),
            $this->row('SMP2', ['Catatan Penjual' => 'kirim sample affiliate @kreator']),
            $this->row('SMP3', ['Harga Satuan' => '0', 'Total Pesanan' => '0']),
            // Pesan dari pembeli tidak dipakai sebagai penanda
            $this->row('CUST2', ['Pesan dari Pembeli' => 'kak warnanya sama kayak sample ya']),
        ]);

        $preview->assertSee('Sample Affiliate')->assertSee('Jenis Pesanan: Pesanan Sampel')->assertSee('2 customer · 3 sample affiliate');

        $types = Order::pluck('order_type', 'order_number');
        $this->assertSame(Order::TYPE_CUSTOMER, $types['CUST1']);
        $this->assertSame(Order::TYPE_CUSTOMER, $types['CUST2']);
        $this->assertSame(Order::TYPE_SAMPLE, $types['SMP1']);
        $this->assertSame(Order::TYPE_SAMPLE, $types['SMP2']);
        $this->assertSame(Order::TYPE_SAMPLE, $types['SMP3']);
        $this->assertStringContainsString('Sample affiliate', Order::where('order_number', 'SMP1')->value('notes'));
    }

    public function test_detection_reads_known_columns_only(): void
    {
        $this->assertNull(BigSellerOrderImport::sampleReason(['Jenis Pesanan' => null, 'Total Pesanan' => '87327']));
        $this->assertNull(BigSellerOrderImport::sampleReason(['Pesan dari Pembeli' => 'sample']));
        $this->assertSame('Penandaan Pesanan: Affiliate', BigSellerOrderImport::sampleReason(['Penandaan Pesanan' => 'Affiliate']));
        $this->assertSame('Total pesanan Rp0', BigSellerOrderImport::sampleReason(['Total Pesanan' => '0.00']));
    }

    public function test_outbound_list_filters_and_order_type_can_be_changed(): void
    {
        $this->makeSku('JER-A-M');
        $this->actingAs($this->userWithRole('OWNER'));
        $customer = Order::create(['order_number' => 'CUST1', 'customer_name' => 'Budi', 'shipping_address' => 'Jl. A', 'status' => 'PENDING']);
        $sample = Order::create(['order_number' => 'SMP1', 'customer_name' => 'Kreator', 'shipping_address' => 'Jl. B', 'status' => 'PENDING', 'order_type' => Order::TYPE_SAMPLE]);

        $this->get(route('gudang.outbound', ['jenis' => 'sample']))->assertOk()->assertSee('SMP1')->assertDontSee('CUST1')->assertSee('Sample Affiliate');
        $this->get(route('gudang.outbound', ['jenis' => 'customer']))->assertOk()->assertSee('CUST1')->assertDontSee('SMP1');

        // Salah tandai bisa dibetulkan dari Ubah Order
        $this->put(route('gudang.outbound.update', $customer->id), [
            'customer_name' => 'Budi', 'shipping_address' => 'Jl. A', 'order_type' => Order::TYPE_SAMPLE,
            'items' => [['sku' => 'JER-A-M', 'qty' => 1]],
        ])->assertRedirect();
        $this->assertTrue($customer->fresh()->isSample());

        // Order manual baru bisa langsung dipilih jenisnya
        $this->post(route('gudang.outbound.store'), [
            'customer_name' => 'Kreator 2', 'shipping_address' => 'Jl. C', 'order_type' => Order::TYPE_SAMPLE,
            'items' => [['sku' => 'JER-A-M', 'qty' => 1]],
        ])->assertRedirect();
        $this->assertTrue(Order::where('customer_name', 'Kreator 2')->firstOrFail()->isSample());
        $this->assertSame(Order::TYPE_SAMPLE, $sample->fresh()->order_type);
    }
}
