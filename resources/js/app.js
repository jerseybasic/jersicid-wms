// ============================================
// IMPORT ALPINE.JS
// ============================================
import Alpine from 'alpinejs';
// CSS dimuat lewat @vite('resources/css/app.css') di <head> setiap layout, tidak diimpor di sini
// (dulu diimpor juga, sehingga setiap halaman memasang link CSS yang sama dua kali).
import { initMotion } from './motion.js';
import { initLiveSearch } from './live-search.js';
import { initBusy } from './busy.js';
import { initScanQueue } from './scan-queue.js';
import { initWorkPoll } from './work-poll.js';

// ============================================
// TEMA - Terang / Gelap / Sistem
// Kelas awal sudah dipasang <x-theme-script> di <head> (tanpa kedip).
// Di sini hanya mengganti, menyimpan, dan memberi tahu halaman (event "themechange").
// ============================================
const THEME_KEY = 'theme';
const darkQuery = window.matchMedia('(prefers-color-scheme: dark)');
let themeSwitchTimer;

function storedTheme() {
    try {
        return localStorage.getItem(THEME_KEY) || 'system';
    } catch (e) {
        return 'system';
    }
}

function resolveTheme(mode) {
    return mode === 'dark' || (mode === 'system' && darkQuery.matches) ? 'dark' : 'light';
}

function applyTheme(mode, animate) {
    const html = document.documentElement;
    const resolved = resolveTheme(mode);

    // Transisi warna hanya selama pergantian, bukan sepanjang waktu
    if (animate && !html.classList.contains(resolved)) {
        html.classList.add('theme-switching');
        clearTimeout(themeSwitchTimer);
        themeSwitchTimer = setTimeout(() => html.classList.remove('theme-switching'), 300);
    }

    html.classList.remove('dark', 'light');
    html.classList.add(resolved);
    html.style.colorScheme = resolved;
    window.dispatchEvent(new CustomEvent('themechange', { detail: { mode, theme: resolved } }));
}

window.theme = {
    get mode() {
        return storedTheme();
    },
    get current() {
        return resolveTheme(storedTheme());
    },
    set(mode) {
        try {
            localStorage.setItem(THEME_KEY, mode);
        } catch (e) {}
        applyTheme(mode, true);
    },
    toggle() {
        this.set(this.current === 'dark' ? 'light' : 'dark');
    },
};

window.toggleTheme = () => window.theme.toggle();

// Mode "Sistem" ikut berubah saat setelan perangkat berubah
darkQuery.addEventListener('change', () => {
    if (storedTheme() === 'system') applyTheme('system', true);
});

// Tab lain mengganti tema
window.addEventListener('storage', (e) => {
    if (e.key === THEME_KEY) applyTheme(storedTheme(), true);
});

// ============================================
// SCAN PAKAI KAMERA HP (dimuat hanya saat tombol kamera ditekan)
// ============================================
window.openCameraScan = (onCode, options) => import('./camera-scan.js').then((m) => m.openCameraScan(onCode, options));

// ============================================
// INITIALIZE ALPINE.JS
// ============================================
// Grafik dashboard: Chart.js dimuat hanya di halaman yang memakainya
window.loadCharts = () => import('./charts.js').then((m) => m.Chart);

// Passkey (sidik jari/Face ID): dimuat hanya saat dipakai
window.passkey = () => import('./passkey.js');

window.Alpine = Alpine;

// Tombol tema (dipakai di header & sidebar)
Alpine.data('themeSwitch', () => ({
    mode: window.theme.mode,
    current: window.theme.current,
    init() {
        window.addEventListener('themechange', (e) => {
            this.mode = e.detail.mode;
            this.current = e.detail.theme;
        });
    },
    set(mode) {
        window.theme.set(mode);
    },
    toggle() {
        window.theme.toggle();
    },
}));

// Passkey bisa dipakai bila browser mendukung dan alamatnya HTTPS (atau localhost)
const passkeyAvailable = () => !!(window.isSecureContext && window.PublicKeyCredential);

// Halaman login: "Ingat saya" + tombol sidik jari/passkey
Alpine.data('loginPage', (urls = {}) => ({
    show: false,
    forgot: false,
    remember: !!urls.remember,
    passkeyOk: passkeyAvailable(),
    busy: false,
    passkeyError: '',
    async passkeyLogin() {
        this.passkeyError = '';
        this.busy = true;
        try {
            const { loginWithPasskey } = await window.passkey();
            const result = await loginWithPasskey(urls.options, urls.login, { remember: this.remember });
            window.location.assign(result.redirect);
        } catch (e) {
            this.passkeyError = e.message;
            this.busy = false;
        }
    },
}));

// Halaman profil: daftarkan perangkat ini sebagai passkey
Alpine.data('passkeyRegister', (urls = {}) => ({
    passkeyOk: passkeyAvailable(),
    alias: '',
    busy: false,
    error: '',
    async register() {
        this.error = '';
        this.busy = true;
        try {
            const { registerPasskey } = await window.passkey();
            await registerPasskey(urls.options, urls.save, { alias: this.alias });
            // Pesan berhasil sudah disimpan server untuk halaman berikutnya
            window.location.reload();
        } catch (e) {
            this.error = e.message;
            this.busy = false;
        }
    },
}));

// Start Alpine
Alpine.start();
initLiveSearch();
initBusy();
initScanQueue();
initWorkPoll();

// ============================================
// MODE APLIKASI (PWA ringan) + PITA "OFFLINE"
// Service worker hanya menyimpan file CSS/JS/gambar/font (lihat public/sw.js), bukan halaman.
// Didaftarkan setelah halaman selesai dimuat supaya tidak berebut jaringan dengan halaman.
// ============================================
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}

function offlineRibbon() {
    let ribbon = null;
    const update = () => {
        if (navigator.onLine) {
            ribbon?.remove();
            ribbon = null;
            return;
        }
        if (ribbon) return;
        ribbon = document.createElement('div');
        ribbon.className = 'offline-ribbon';
        ribbon.setAttribute('role', 'status');
        ribbon.textContent = 'Offline: koneksi terputus. Scan tetap bisa dan disimpan di HP; tombol simpan lain menunggu koneksi kembali.';
        document.body.appendChild(ribbon);
    };
    window.addEventListener('online', () => {
        const wasOffline = !!ribbon;
        update();
        if (wasOffline) window.toast?.('Koneksi kembali tersambung.', 'success');
    });
    window.addEventListener('offline', update);
    update();
}
offlineRibbon();

// Animasi pindah menu: tunggu Alpine selesai menata sidebar (judul grup, lebar), lalu jalankan
requestAnimationFrame(() => initMotion());

// ============================================
// AUTO-UPPERCASE UNTUK INPUT SKU
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    // Auto-uppercase untuk semua input dengan class 'sku-input'
    document.querySelectorAll('.sku-input').forEach(input => {
        input.addEventListener('input', function(e) {
            this.value = this.value.toUpperCase();
        });
    });

    // Auto-uppercase untuk semua input dengan name yang mengandung 'sku'
    document.querySelectorAll('input[name*="sku"]').forEach(input => {
        input.addEventListener('input', function(e) {
            this.value = this.value.toUpperCase();
        });
    });

    // Auto-uppercase untuk input SKU di stock opname
    document.querySelectorAll('input[name*="SKU"], input[name*="sku"]').forEach(input => {
        input.addEventListener('input', function(e) {
            this.value = this.value.toUpperCase();
        });
    });
});
