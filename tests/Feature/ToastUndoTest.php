<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesWarehouseData;
use Tests\TestCase;

class ToastUndoTest extends TestCase
{
    use CreatesWarehouseData, RefreshDatabase;

    public function test_supplier_status_toggle_can_be_undone_from_toast(): void
    {
        $owner = $this->userWithRole('OWNER');
        $supplier = $this->makeSupplier();
        $this->assertSame('AKTIF', $supplier->status);

        $this->actingAs($owner)->from(route('suppliers.index'))
            ->patch(route('suppliers.toggle-status', $supplier->id))
            ->assertRedirect(route('suppliers.index'))
            ->assertSessionHas('undo.url', route('suppliers.toggle-status', $supplier->id));
        $this->assertSame('NONAKTIF', $supplier->fresh()->status);

        $this->get(route('suppliers.index'))->assertOk()
            ->assertSee('class="toast-undo"', false)
            ->assertSee('action="' . route('suppliers.toggle-status', $supplier->id) . '"', false)
            ->assertSee('name="_method" value="PATCH"', false)
            ->assertSee('Batalkan');

        $this->from(route('suppliers.index'))
            ->patch(route('suppliers.toggle-status', $supplier->id), ['undone' => 1])
            ->assertSessionMissing('undo');
        $this->assertSame('AKTIF', $supplier->fresh()->status);
        $this->get(route('suppliers.index'))->assertOk()->assertDontSee('class="toast-undo"', false);
    }
}
