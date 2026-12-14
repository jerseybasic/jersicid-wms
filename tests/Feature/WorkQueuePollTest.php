<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\CreatesWarehouseData;
use Tests\TestCase;

/**
 * Lonceng "Tugas Hari Ini" diperbarui otomatis lewat GET tugas/ringkas.
 */
class WorkQueuePollTest extends TestCase
{
    use CreatesWarehouseData, RefreshDatabase;

    public function test_poll_returns_bell_badge_and_list_html(): void
    {
        $this->get(route('work-queue.poll'))->assertRedirect();

        $owner = $this->userWithRole('OWNER');
        $page = $this->actingAs($owner)->get(route('dashboard.owner'));
        $page->assertOk()->assertSee('data-work-poll="' . route('work-queue.poll') . '"', false)
            ->assertSee('Tabel padat');   // mode tabel padat di menu akun

        $res = $this->getJson(route('work-queue.poll'))->assertOk()
            ->assertJsonStructure(['total', 'badge', 'list'])
            ->assertJsonMissingPath('queue')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringContainsString('Tugas Hari Ini', $res->json('list'));
        $this->assertSame($res->json('total') > 0, str_contains($res->json('badge'), 'data-work-badge'));

        $this->getJson(route('work-queue.poll', ['queue' => 1]))->assertOk()
            ->assertJsonPath('queue', fn ($html) => str_contains($html, 'data-work-queue'));
    }
}
