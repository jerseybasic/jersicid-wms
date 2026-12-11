{{--
    Menjaga posisi gulir halaman setelah halaman dimuat ulang (mis. setelah lapor "barang tidak ada di rak",
    simpan jumlah manual, atau muat ulang otomatis saat semua item selesai) di halaman picking dan packing,
    supaya petugas tetap di barang yang terakhir diklik, tidak kembali ke atas.
    Hanya aktif di halaman yang punya penanda [data-keep-scroll], dan hanya jika halaman sebelumnya
    adalah halaman yang sama. Ada pesan galat merah ([data-scroll-top]) = tetap mulai dari atas supaya terbaca.
--}}
<script>
    (function () {
        var main = document.getElementById('main-content');
        if (!main || !document.querySelector('[data-keep-scroll]')) return;
        var key = 'page-scroll';

        function save() {
            try {
                sessionStorage.setItem(key, JSON.stringify({ path: location.pathname, top: main.scrollTop, at: Date.now() }));
            } catch (e) {}
        }

        var saved = null;
        try {
            saved = JSON.parse(sessionStorage.getItem(key) || 'null');
            sessionStorage.removeItem(key);
        } catch (e) {}

        var restoreTo = saved && saved.path === location.pathname && Date.now() - saved.at < 30 * 60 * 1000
            && !document.querySelector('[data-scroll-top]') ? saved.top : null;

        function restore() {
            if (restoreTo !== null) main.scrollTop = restoreTo;
        }

        restore();
        // Bagian yang disembunyikan/ditampilkan Alpine baru berubah setelah Alpine jalan, jadi pulihkan lagi setelahnya
        if (window.Alpine) {
            requestAnimationFrame(restore);
        } else {
            document.addEventListener('alpine:initialized', function () { requestAnimationFrame(restore); });
        }

        window.addEventListener('pagehide', save);
        // Form biasa (POST lalu kembali ke halaman ini): simpan juga saat dikirim
        document.addEventListener('submit', save, true);
    })();
</script>
