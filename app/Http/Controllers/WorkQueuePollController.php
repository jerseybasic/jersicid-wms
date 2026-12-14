<?php

namespace App\Http\Controllers;

use App\Services\WorkQueue;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;

/**
 * Pembaruan otomatis lonceng "Tugas Hari Ini" (dan kartu di dashboard) tanpa muat ulang halaman.
 * Dipanggil resources/js/work-poll.js tiap 60 detik selama tab terlihat.
 */
class WorkQueuePollController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $items = WorkQueue::for($request->user());
        $total = array_sum(array_column($items, 'count'));
        $data = [
            'total' => $total,
            'badge' => Blade::render('<x-work-bell-badge :total="$total" />', ['total' => $total]),
            'list' => Blade::render('<x-work-bell-list :items="$items" :total="$total" />', ['items' => $items, 'total' => $total]),
        ];
        if ($request->boolean('queue')) {
            $data['queue'] = Blade::render('<x-work-queue :items="$items" />', ['items' => $items]);
        }

        return response()->json($data)->header('Cache-Control', 'no-store, private');
    }
}
