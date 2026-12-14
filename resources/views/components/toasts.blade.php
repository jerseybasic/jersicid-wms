{{-- Notifikasi seragam (toast) untuk semua halaman.
     - Pesan dari server (session success / error / warning / info / status) dicetak langsung di HTML,
       jadi tetap terbaca walau JavaScript belum termuat.
     - Dari JavaScript: window.toast('Pesan', 'success' | 'error' | 'warning' | 'info').
     - Berhasil/info hilang sendiri setelah 6 detik (berhenti saat disentuh/ditunjuk). Gagal & peringatan
       tetap tampil sampai ditutup, supaya tidak terlewat. Pesan panjang juga tidak hilang sendiri.
     - HP: di atas, di bawah header (tidak menutupi tombol scan/aksi di bawah). Desktop: pojok kanan atas. --}}
@php
    $flash = collect(['success', 'error', 'warning', 'info', 'status'])
        ->filter(fn ($key) => filled(session($key)) && is_string(session($key)))
        ->map(fn ($key) => ['type' => $key === 'status' ? 'info' : $key, 'message' => session($key)])
        ->values();
@endphp

<div class="toast-stack" data-toasts aria-live="polite">
    @foreach ($flash as $item)
        <div class="toast toast-{{ $item['type'] }}" role="{{ $item['type'] === 'error' ? 'alert' : 'status' }}" data-toast="{{ $item['type'] }}">
            <span class="toast-icon" aria-hidden="true"></span>
            <p class="toast-text">{{ $item['message'] }}</p>
            <button type="button" class="toast-close" data-toast-close aria-label="Tutup pesan">&times;</button>
        </div>
    @endforeach
</div>

@once
    <script>
        (function () {
            var stack = document.querySelector('[data-toasts]');
            var AUTO_HIDE = 6000;

            function close(el) {
                if (!el || el.classList.contains('is-leaving')) return;
                el.classList.add('is-leaving');
                setTimeout(function () { el.remove(); }, 200);
            }

            function arm(el) {
                var type = el.getAttribute('data-toast');
                el.querySelector('[data-toast-close]').addEventListener('click', function () { close(el); });
                // Pesan panjang (mis. hasil import) tidak hilang sendiri supaya sempat dibaca
                if ((type !== 'success' && type !== 'info') || el.textContent.trim().length > 140) return;
                var timer = setTimeout(function () { close(el); }, AUTO_HIDE);
                var hold = function () { clearTimeout(timer); };
                el.addEventListener('pointerenter', hold);
                el.addEventListener('touchstart', hold, { passive: true });
                el.addEventListener('pointerleave', function () { timer = setTimeout(function () { close(el); }, 2000); });
            }

            stack.querySelectorAll('[data-toast]').forEach(arm);

            window.toast = function (message, type) {
                type = ['success', 'error', 'warning', 'info'].indexOf(type) >= 0 ? type : 'info';
                var el = document.createElement('div');
                el.className = 'toast toast-' + type;
                el.setAttribute('role', type === 'error' ? 'alert' : 'status');
                el.setAttribute('data-toast', type);
                el.innerHTML = '<span class="toast-icon" aria-hidden="true"></span><p class="toast-text"></p>'
                    + '<button type="button" class="toast-close" data-toast-close aria-label="Tutup pesan">&times;</button>';
                el.querySelector('.toast-text').textContent = message;
                stack.appendChild(el);
                // Maksimal 3 toast sekaligus
                while (stack.children.length > 3) stack.firstElementChild.remove();
                arm(el);
                return el;
            };
        })();
    </script>
@endonce
