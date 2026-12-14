<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Concerns\CreatesWarehouseData;
use Tests\TestCase;

/**
 * Scan yang dikirim ulang (antrean scan offline) dengan X-Scan-Id yang sama hanya diproses sekali.
 */
class ScanOnceTest extends TestCase
{
    use CreatesWarehouseData, RefreshDatabase;

    private int $hits = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware(['web', 'auth', 'scan.once'])->post('/_test/scan', function () {
            $this->hits++;

            return response()->json(['ok' => true, 'count' => $this->hits]);
        });
    }

    public function test_same_scan_id_is_processed_once(): void
    {
        $user = $this->userWithRole('STAFF_GUDANG');

        $first = $this->actingAs($user)->withHeaders(['X-Scan-Id' => 'abc-12345678'])->postJson('/_test/scan', ['code' => 'X']);
        $first->assertOk()->assertJson(['count' => 1])->assertHeaderMissing('X-Scan-Replayed');

        $again = $this->withHeaders(['X-Scan-Id' => 'abc-12345678'])->postJson('/_test/scan', ['code' => 'X']);
        $again->assertOk()->assertJson(['count' => 1])->assertHeader('X-Scan-Replayed', '1');
        $this->assertSame(1, $this->hits);

        // Scan baru (ID lain) tetap diproses
        $this->withHeaders(['X-Scan-Id' => 'abc-87654321'])->postJson('/_test/scan', ['code' => 'X'])->assertJson(['count' => 2]);

        // Tanpa ID atau ID tidak sah: selalu diproses
        $this->flushHeaders()->postJson('/_test/scan', ['code' => 'X'])->assertJson(['count' => 3]);
        $this->withHeaders(['X-Scan-Id' => 'bad id!'])->postJson('/_test/scan', ['code' => 'X'])->assertJson(['count' => 4]);
    }
}
