@props(['items' => [], 'total' => 0])
{{-- Isi daftar lonceng "Tugas Hari Ini" di header. Dipakai di layout dan oleh pembaruan otomatis
     (GET tugas/ringkas, lihat resources/js/work-poll.js). --}}
<div class="bg-gradient-to-br from-slate-800 to-slate-900 border-b border-slate-700 px-5 py-4">
    <h3 class="text-sm font-bold text-white">Tugas Hari Ini</h3>
    <p class="text-xs text-slate-400">
        {{ $total > 0 ? $total . ' pekerjaan menunggu' : 'Tidak ada pekerjaan yang menunggu' }}
    </p>
</div>

<div class="max-h-96 overflow-y-auto custom-scrollbar">
    @forelse (collect($items)->where('count', '>', 0) as $item)
        <a href="{{ $item['url'] }}"
            class="flex items-center justify-between gap-3 px-5 py-3 border-b border-slate-800 hover:bg-slate-800/50 transition-colors">
            <span class="min-w-0">
                <span class="block text-sm text-white font-medium truncate">{{ $item['label'] }}</span>
                <span class="block text-xs text-slate-400 truncate">{{ $item['hint'] }}</span>
            </span>
            <span class="flex-shrink-0 min-w-[2rem] px-2 py-1 rounded-lg bg-cyan-500/15 text-cyan-400 text-sm font-bold text-center">
                {{ $item['count'] }}
            </span>
        </a>
    @empty
        <div class="px-5 py-10 text-center">
            <p class="text-sm text-emerald-400 font-medium">Semua beres</p>
            <p class="text-xs text-slate-500 mt-1">Tidak ada order, PO, atau opname yang menunggu.</p>
        </div>
    @endforelse
</div>
