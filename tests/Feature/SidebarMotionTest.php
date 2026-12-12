<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesWarehouseData;
use Tests\TestCase;

/**
 * Sidebar: lebar sidebar disiapkan sebelum halaman digambar (tanpa lompatan saat pindah menu),
 * dan menu aktif tetap ditandai dari server (animasi GSAP hanya memperhalus).
 */
class SidebarMotionTest extends TestCase
{
    use CreatesWarehouseData, RefreshDatabase;

    public function test_layout_sets_sidebar_state_before_paint_and_marks_active_menu(): void
    {
        $html = $this->actingAs($this->userWithRole('OWNER'))
            ->get(route('dashboard.owner'))
            ->assertOk()
            ->getContent();

        // Skrip di <head>: pasang data-sb sebelum <body>
        $head = strstr($html, '<body', true);
        $this->assertStringContainsString("html.setAttribute('data-sb'", $head);
        $this->assertStringContainsString("'pt-enter'", $head);

        // Menu aktif tetap ditandai dari server, dengan aria-current
        $this->assertMatchesRegularExpression('/class="sb-link is-active"[^>]*aria-current="page"/', $html);

        // Sidebar diberi tanda siap setelah Alpine selesai menata
        $this->assertStringContainsString("'sb-ready'", $html);
    }
}
