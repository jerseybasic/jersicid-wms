<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Di mode terang, text-white berubah jadi teks gelap (lihat tailwind.config.js). Tombol berwarna penuh
 * (bg-cyan-600, bg-red-600/80, ...) harus memakai text-on-accent supaya tulisannya tetap putih.
 */
class LightModeButtonTextTest extends TestCase
{
    public function test_solid_accent_buttons_use_on_accent_text(): void
    {
        $root = dirname(__DIR__, 2) . '/resources/views';
        $solid = '/(?<![\w:-])bg-(?:cyan|emerald|red|amber|blue|green|teal|indigo|purple|pink|orange|sky|rose|violet)-(?:500|600|700)(?:\/[5-9]0)?(?![\w\/-])/';
        $bad = [];

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
        foreach ($files as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php') || str_contains($file->getPathname(), '/mail/')) {
                continue;
            }
            preg_match_all('/class="([^"]*)"/', file_get_contents($file->getPathname()), $m);
            foreach ($m[1] as $class) {
                if (! str_contains($class, '{{') && preg_match($solid, $class) && preg_match('/(?<![\w:-])text-white(?![\w\/-])/', $class)) {
                    $bad[] = str_replace($root . '/', '', $file->getPathname()) . ': ' . $class;
                }
            }
        }

        $this->assertSame([], $bad, "Ganti text-white dengan text-on-accent:\n" . implode("\n", $bad));
    }
}
