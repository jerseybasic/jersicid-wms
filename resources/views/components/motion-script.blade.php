{{-- Dipasang di <head>, sebelum halaman digambar.
     1. Lebar sidebar (terbuka/ringkas) sudah benar sejak gambar pertama, jadi sidebar tidak
        "melompat" atau berkedip setiap pindah menu sebelum Alpine selesai dimuat.
     2. Pindah ke halaman lain lewat menu: isi halaman disiapkan untuk muncul halus (diatur GSAP
        di resources/js/motion.js). Muat ulang halaman yang sama (mis. picking/packing) tidak dianimasi.
        Cadangan: bila skrip gagal dimuat, isi tetap tampil sendiri setelah 0,8 detik. --}}
<script>
    (function () {
        var html = document.documentElement;
        var w = window.innerWidth;
        var open = w >= 1280;
        if (w < 1024) {
            open = false;
        } else {
            try { var saved = localStorage.getItem('sidebar-open'); if (saved !== null) open = saved === '1'; } catch (e) {}
        }
        html.setAttribute('data-sb', open ? 'open' : 'closed');

        var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var from = null;
        try { from = JSON.parse(sessionStorage.getItem('nav-from') || 'null'); } catch (e) {}
        // Browser yang mendukung View Transitions antar-halaman sudah menyilangkan halaman sendiri
        // (lihat app.css), jadi animasi GSAP tidak dijalankan dua kali.
        var crossDoc = 'CSSViewTransitionRule' in window;
        if (!reduce && !crossDoc && from && from.path !== location.pathname && Date.now() - from.at < 10000) {
            html.classList.add('pt-enter');
            setTimeout(function () { html.classList.remove('pt-enter'); }, 800);
        }
    })();
</script>
