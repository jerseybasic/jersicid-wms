// ============================================
// GRAFIK DASHBOARD (Chart.js dari bundel sendiri, dimuat hanya di halaman yang memakainya)
// Hanya bagian yang dipakai yang didaftarkan (garis + donat), jadi file jauh lebih kecil
// daripada Chart.js lengkap dari CDN. Dipanggil lewat window.loadCharts() (lihat app.js).
// ============================================
import {
    Chart,
    LineController,
    LineElement,
    PointElement,
    LinearScale,
    CategoryScale,
    Filler,
    Tooltip,
    DoughnutController,
    ArcElement,
} from 'chart.js';

Chart.register(LineController, LineElement, PointElement, LinearScale, CategoryScale, Filler, Tooltip, DoughnutController, ArcElement);

// "Kurangi gerakan": grafik langsung tampil tanpa animasi
if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    Chart.defaults.animation = false;
}

export { Chart };
