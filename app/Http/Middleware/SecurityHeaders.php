<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        // Security headers untuk production
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        // Header lama ini sudah usang dan bisa memicu bug di browser modern
        $response->headers->set('X-XSS-Protection', '0');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // Kamera hanya untuk situs ini sendiri (scan barcode pakai kamera HP)
        $response->headers->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()');

        $response->headers->remove('X-Powered-By');

        // Halaman yang butuh login jangan disimpan di cache browser/proxy. Kecuali respons yang sengaja
        // memberi masa simpan sendiri (mis. foto profil: URL-nya berubah tiap foto diganti), supaya
        // avatar di sidebar tidak diunduh ulang di setiap halaman.
        if ($request->user() && ! str_contains((string) $response->headers->get('Cache-Control'), 'max-age')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        // HSTS untuk HTTPS
        if ($request->secure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
