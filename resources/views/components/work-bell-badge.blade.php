@props(['total' => 0])
@if ($total > 0)
    <span data-work-badge
        class="absolute -top-1 -right-1 min-w-[1.25rem] h-5 px-1 bg-gradient-to-br from-red-500 to-pink-600 text-on-accent text-[10px] font-bold rounded-full flex items-center justify-center border-2 border-slate-900 shadow-lg shadow-red-500/50">
        {{ $total > 99 ? '99+' : $total }}
    </span>
@endif
