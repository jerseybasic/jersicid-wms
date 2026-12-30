<?php

namespace Tests\Feature;

use App\Models\CourierHandover;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesWarehouseData;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use CreatesWarehouseData, RefreshDatabase;

    private function openHandoverWithParcel(): CourierHandover
    {
        $this->makeSku('JSC-A-L');
        $order = Order::create(['order_number' => 'ORD-1', 'customer_name' => 'Budi', 'shipping_address' => 'Bandung', 'courier' => 'SPX Standard', 'tracking_number' => 'SPXID001', 'status' => 'READY_TO_SHIP', 'packed_at' => now()]);
        OrderItem::create(['order_id' => $order->id, 'sku' => 'JSC-A-L', 'qty_ordered' => 1, 'price' => 1000]);
        $this->actingAs($this->userWithRole('STAFF_GUDANG'));
        $this->post(route('gudang.handover.store'), ['courier' => 'SPX']);
        $handover = CourierHandover::firstOrFail();
        $this->postJson(route('gudang.handover.scan', $handover), ['code' => 'SPXID001'])->assertOk();

        return $handover;
    }

    public function test_signature_that_is_not_a_real_png_is_rejected(): void
    {
        Storage::fake('local');
        $handover = $this->openHandoverWithParcel();

        $html = 'data:image/png;base64,' . base64_encode('<html><script>alert(1)</script></html>');
        $this->post(route('gudang.handover.finish', $handover), ['signature' => $html])->assertSessionHasErrors('signature');

        $this->assertSame('OPEN', $handover->fresh()->status);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_proof_file_that_is_not_an_image_is_never_served(): void
    {
        Storage::fake('local');
        $handover = $this->openHandoverWithParcel();
        Storage::disk('local')->put('serah-terima/x/tanda-tangan.png', '<html><script>alert(1)</script></html>');
        $handover->forceFill(['signature_path' => 'serah-terima/x/tanda-tangan.png'])->save();

        $this->get(route('gudang.handover.proof', [$handover, 'tanda-tangan']))->assertNotFound();
    }

    public function test_changing_email_needs_current_password(): void
    {
        $user = $this->userWithRole('STAFF_GUDANG');
        $user->forceFill(['password' => Hash::make('rahasia-lama-123')])->save();
        $this->actingAs($user);

        $this->put(route('settings.profile.update'), ['name' => $user->name, 'email' => 'penyusup@contoh.id'])
            ->assertSessionHasErrors('current_password');
        $this->assertNotSame('penyusup@contoh.id', $user->fresh()->email);

        $this->put(route('settings.profile.update'), ['name' => $user->name, 'email' => 'penyusup@contoh.id', 'current_password' => 'salah'])
            ->assertSessionHasErrors('current_password');

        $this->put(route('settings.profile.update'), ['name' => 'Nama Baru', 'email' => $user->email])
            ->assertSessionHasNoErrors();
        $this->assertSame('Nama Baru', $user->fresh()->name);

        $this->put(route('settings.profile.update'), ['name' => 'Nama Baru', 'email' => 'baru@contoh.id', 'current_password' => 'rahasia-lama-123'])
            ->assertSessionHasNoErrors();
        $this->assertSame('baru@contoh.id', $user->fresh()->email);
    }

    public function test_client_cannot_fake_its_ip_with_forwarded_header(): void
    {
        Route::get('/_tes-ip', fn () => request()->ip())->middleware('web');

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
            ->withHeader('X-Forwarded-For', '1.2.3.4')
            ->get('/_tes-ip')->assertSee('203.0.113.9');

        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeader('X-Forwarded-For', '1.2.3.4, 198.51.100.7')
            ->get('/_tes-ip')->assertSee('198.51.100.7');
    }

    public function test_pages_send_basic_content_security_policy(): void
    {
        $this->get(route('login'))
            ->assertHeader('Content-Security-Policy', "base-uri 'self'; object-src 'none'; frame-ancestors 'self'")
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
