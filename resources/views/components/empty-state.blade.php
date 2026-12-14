@props([
    // Judul singkat saat daftar memang masih kosong
    'title' => 'Belum ada data',
    // Penjelasan satu kalimat: apa yang biasanya muncul di sini
    'text' => null,
    // Tombol aksi berikutnya (opsional)
    'actionUrl' => null,
    'actionLabel' => null,
    // Kolom tabel: bila diisi, dibungkus <tr><td colspan>
    'colspan' => null,
])

@php
    // Daftar kosong karena pencarian/filter, bukan karena belum ada data
    $filtered = collect(request()->except('page'))->filter(fn ($v) => filled($v))->isNotEmpty();
@endphp

@if ($colspan)<tr><td colspan="{{ $colspan }}">@endif
<div class="empty-state">
    <div class="empty-state-icon" aria-hidden="true">
        @if ($filtered)
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M11 18a7 7 0 110-14 7 7 0 010 14z"/></svg>
        @else
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 13V7a2 2 0 00-2-2H6a2 2 0 00-2 2v6m16 0v4a2 2 0 01-2 2H6a2 2 0 01-2-2v-4m16 0h-4l-2 3h-4l-2-3H4"/></svg>
        @endif
    </div>
    @if ($filtered)
        <p class="empty-state-title">Tidak ada yang cocok dengan pencarian atau filter ini</p>
        <p class="empty-state-text">Coba kata kunci lain, atau tampilkan semua data.</p>
        <a href="{{ url()->current() }}" class="empty-state-action is-secondary">Hapus filter</a>
    @else
        <p class="empty-state-title">{{ $title }}</p>
        @if ($text)
            <p class="empty-state-text">{{ $text }}</p>
        @endif
        @if ($actionUrl && $actionLabel)
            <a href="{{ $actionUrl }}" class="empty-state-action">{{ $actionLabel }}</a>
        @endif
    @endif
</div>
@if ($colspan)</td></tr>@endif
