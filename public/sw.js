/*
 * Service worker JERSIC.ID WMS (ringan).
 * - HANYA menyimpan file statis: CSS/JS hasil build (/build/, nama berisi hash sehingga aman disimpan lama),
 *   gambar (/images/), dan font. Halaman HTML TIDAK PERNAH disimpan: data gudang selalu dari server,
 *   dan HP yang dipakai bergantian tidak menyimpan isi halaman orang lain.
 * - Saat koneksi putus dan staf membuka halaman, tampil halaman "Offline" kecil (/offline.html).
 * Ganti VERSION untuk membuang simpanan lama.
 */
const VERSION = 'v1';
const STATIC_CACHE = 'jersic-static-' + VERSION;
const OFFLINE_URL = '/offline.html';
const MAX_ENTRIES = 80;

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(STATIC_CACHE).then((cache) => cache.add(new Request(OFFLINE_URL, { cache: 'reload' }))));
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k.startsWith('jersic-') && k !== STATIC_CACHE).map((k) => caches.delete(k))))
            .then(() => self.clients.claim()),
    );
});

function isStatic(url) {
    if (url.origin === self.location.origin) {
        return url.pathname.startsWith('/build/') || url.pathname.startsWith('/images/');
    }
    return url.hostname === 'fonts.bunny.net';
}

async function trim(cache) {
    const keys = await cache.keys();
    for (let i = 0; i < keys.length - MAX_ENTRIES; i++) await cache.delete(keys[i]);
}

async function cacheFirst(request) {
    const cache = await caches.open(STATIC_CACHE);
    const hit = await cache.match(request);
    if (hit) return hit;
    const response = await fetch(request);
    if (response.ok || response.type === 'opaque') {
        cache.put(request, response.clone()).then(() => trim(cache));
    }
    return response;
}

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET') return;
    const url = new URL(request.url);

    if (isStatic(url)) {
        event.respondWith(cacheFirst(request));
        return;
    }

    // Pindah halaman: selalu dari server; bila jaringan putus, tampilkan halaman Offline
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));
    }
});
