<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Satu scan diproses satu kali saja.
 *
 * Kotak scan mengirim header X-Scan-Id (acak per scan). Bila koneksi putus setelah server
 * memproses scan tetapi sebelum HP menerima jawabannya, HP mengirim ulang scan yang sama
 * (antrean scan offline). Jawaban pertama disimpan 30 menit dan dikirim ulang apa adanya,
 * sehingga barang tidak terhitung dua kali.
 */
class ScanOnce
{
    private const MINUTES = 30;

    public function handle(Request $request, Closure $next): Response
    {
        $id = (string) $request->header('X-Scan-Id', '');
        if (! preg_match('/^[A-Za-z0-9-]{8,64}$/', $id) || ! $request->user()) {
            return $next($request);
        }

        $key = 'scan-once:' . $request->user()->id . ':' . $id;
        if (($cached = Cache::get($key)) !== null) {
            return new JsonResponse($cached['data'], $cached['status'], ['X-Scan-Replayed' => '1']);
        }

        $response = $next($request);

        if ($response instanceof JsonResponse && $response->getStatusCode() < 500) {
            Cache::put($key, ['data' => $response->getData(true), 'status' => $response->getStatusCode()], now()->addMinutes(self::MINUTES));
        }

        return $response;
    }
}
