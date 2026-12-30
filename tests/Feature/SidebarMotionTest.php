<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesWarehouseData;
use Tests\TestCase;

class SidebarMotionTest extends TestCase
{
    use CreatesWarehouseData, RefreshDatabase;

    public function test_layout_sets_sidebar_state_before_paint_and_marks_active_menu(): void
    {
        $html = $this->actingAs($this->userWithRole('OWNER'))
            ->get(route('dashboard.owner'))
            ->assertOk()
            ->getContent();

        $head = strstr($html, '<body', true);
        $this->assertStringContainsString("html.setAttribute('data-sb'", $head);
        $this->assertStringContainsString("'pt-enter'", $head);
        $this->assertMatchesRegularExpression('/class="sb-link is-active"[^>]*aria-current="page"/', $html);
        $this->assertStringContainsString("'sb-ready'", $html);
    }
}
