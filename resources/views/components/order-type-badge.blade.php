@props(['order', 'type' => null])
{{-- Tanda pesanan sample affiliate. Pesanan customer biasa tidak diberi tanda supaya daftar tetap bersih. --}}
@php
    $type ??= is_array($order) ? ($order['order_type'] ?? null) : $order?->order_type;
@endphp
@if ($type === \App\Models\Order::TYPE_SAMPLE)
    <span {{ $attributes->merge(['class' => 'inline-block px-2 py-0.5 rounded-md text-[11px] font-bold bg-fuchsia-500/20 text-fuchsia-300 border border-fuchsia-500/40']) }} title="Kiriman sample untuk affiliate/kreator, bukan pesanan pembeli">Sample Affiliate</span>
@endif
