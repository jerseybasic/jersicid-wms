// ============================================
// ANIMASI PINDAH MENU (GSAP)
// - Penanda menu aktif di sidebar (desktop) bergeser halus ke menu yang diklik,
//   langsung saat diklik (tidak menunggu server), lalu melanjutkan dari posisi terakhir
//   di halaman berikutnya. Tidak ada garis/celah di tepi kanan.
// - Isi halaman muncul halus (pudar + naik sedikit, maks. ~0,4 detik) hanya saat pindah
//   halaman lewat menu. Muat ulang halaman yang sama (picking/packing, kirim form) tidak dianimasi
//   supaya scan barcode tetap cepat.
// - Hormati "kurangi gerakan" (prefers-reduced-motion): semua animasi dimatikan.
// - Mengikuti skill resmi GSAP (Core, Utils, Frameworks): gsap.defaults, mapRange/clamp,
//   gsap.matchMedia + ctx.add untuk tween dari klik. ScrollTrigger & Timeline sengaja tidak dipakai
//   (tidak ada animasi gulir/berurutan yang dibutuhkan; menambah ukuran file di HP).
// - Semua tween & listener dibungkus gsap.matchMedia() sehingga otomatis dibersihkan
//   saat ukuran layar/setelan berubah.
// ============================================
import { gsap } from 'gsap';

// Satu gaya gerak untuk seluruh aplikasi (skill GSAP Core: gsap.defaults)
gsap.defaults({ duration: 0.3, ease: 'power2.out' });

// Lama geseran mengikuti jarak: dekat = cepat, jauh = sedikit lebih lama, tetap di 0,25-0,45 detik
// (skill GSAP Utils: fungsi mapRange + clamp yang dipakai ulang)
const slideDuration = gsap.utils.pipe(
    (px) => Math.abs(px),
    gsap.utils.mapRange(0, 600, 0.25, 0.45),
    gsap.utils.clamp(0.25, 0.45),
);

const NAV_FROM_KEY = 'nav-from';
const DESKTOP = '(min-width: 1024px)';
const MOTION_OK = '(prefers-reduced-motion: no-preference)';

function readNavFrom() {
    try {
        const v = JSON.parse(sessionStorage.getItem(NAV_FROM_KEY) || 'null');
        sessionStorage.removeItem(NAV_FROM_KEY);
        return v && Date.now() - v.at < 10000 && v.path !== location.pathname ? v : null;
    } catch (e) {
        return null;
    }
}

function writeNavFrom(data) {
    try {
        sessionStorage.setItem(NAV_FROM_KEY, JSON.stringify({ ...data, path: location.pathname, at: Date.now() }));
    } catch (e) {}
}

// Klik biasa di menu (bukan Ctrl/Cmd/tengah, bukan tab baru)
function isPlainNav(e, link) {
    return !e.defaultPrevented && e.button === 0 && !e.metaKey && !e.ctrlKey && !e.shiftKey && !e.altKey
        && (!link.target || link.target === '_self') && link.origin === location.origin;
}

function sidebarIndicator(nav, from, animate, ctx) {
    const indicator = document.createElement('span');
    indicator.className = 'sb-indicator';
    indicator.setAttribute('aria-hidden', 'true');
    nav.prepend(indicator);
    document.documentElement.classList.add('sb-ind');

    let active = nav.querySelector('.sb-link.is-active');
    let baseTop = 0;

    const visible = (el) => !!(el && el.offsetParent);

    // Letakkan penanda tepat di menu aktif (posisi dasar, tanpa geseran GSAP)
    const place = () => {
        if (!visible(active)) {
            indicator.style.visibility = 'hidden';
            return;
        }
        baseTop = active.offsetTop;
        indicator.style.visibility = '';
        indicator.style.top = `${baseTop}px`;
        indicator.style.height = `${active.offsetHeight}px`;
    };

    const currentTop = () => baseTop + (Number(gsap.getProperty(indicator, 'y')) || 0);

    place();

    // Lanjutkan geseran dari posisi di halaman sebelumnya
    if (animate && from && typeof from.top === 'number' && visible(active)) {
        const delta = from.top - baseTop;
        if (Math.abs(delta) > 1) {
            gsap.fromTo(indicator, { y: delta }, { y: 0, duration: slideDuration(delta), ease: 'power3.out', overwrite: 'auto' });
        }
    } else if (animate && visible(active) && from) {
        gsap.from(indicator, { autoAlpha: 0, x: 14, clearProps: 'opacity,visibility,transform' });
    }

    // Judul grup muncul/hilang saat sidebar dibuka/diringkas atau saat cari menu: posisi ikut menyesuaikan
    const ro = new ResizeObserver(() => {
        const y = Number(gsap.getProperty(indicator, 'y')) || 0;
        if (gsap.isTweening(indicator) || Math.abs(y) > 0.5) return;
        place();
    });
    nav.querySelectorAll(':scope > div').forEach((g) => ro.observe(g));

    // Tween yang dibuat saat klik didaftarkan ke context matchMedia (ctx.add dengan nama; tanpa nama
    // fungsinya langsung dijalankan) supaya ikut
    // dibersihkan otomatis saat layar berubah ke HP atau setelan "kurangi gerakan" dinyalakan.
    const onClick = ctx.add('sidebarClick', (e) => {
        const link = e.target.closest('a.sb-link');
        if (!link || !isPlainNav(e, link) || link === active) return;

        const startTop = visible(active) ? currentTop() : null;
        if (active) active.classList.remove('is-active');
        link.classList.add('is-active');
        active = link;

        if (animate && startTop !== null) {
            // Geser ke menu baru sambil menunggu halaman berikutnya dimuat
            gsap.killTweensOf(indicator);
            place();
            const delta = startTop - baseTop;
            gsap.fromTo(indicator, { y: delta }, { y: 0, duration: slideDuration(delta), ease: 'power3.out' });
        } else {
            place();
        }
        writeNavFrom({ top: startTop });
    });

    // Simpan posisi penanda saat ini (bisa masih di tengah geseran) untuk halaman berikutnya
    const onHide = () => {
        try {
            const v = JSON.parse(sessionStorage.getItem(NAV_FROM_KEY) || 'null');
            if (v && v.path === location.pathname) writeNavFrom({ top: visible(active) ? currentTop() : null });
        } catch (e) {}
    };

    nav.addEventListener('click', onClick);
    window.addEventListener('pagehide', onHide);

    return () => {
        nav.removeEventListener('click', onClick);
        window.removeEventListener('pagehide', onHide);
        ro.disconnect();
        indicator.remove();
        document.documentElement.classList.remove('sb-ind');
    };
}

// Isi halaman: pilih bagian-bagian utama (kartu/baris) supaya muncul bertahap
function pageTargets(main) {
    let el = main;
    for (let i = 0; i < 3 && el.children.length === 1; i++) el = el.children[0];
    const kids = gsap.utils.toArray(el.children).filter((c) => !['SCRIPT', 'STYLE', 'TEMPLATE'].includes(c.tagName));
    return kids.length ? kids : [el];
}

export function initMotion() {
    const html = document.documentElement;
    const nav = document.querySelector('.app-sidebar nav');
    const main = document.getElementById('main-content');
    const from = readNavFrom();
    const mm = gsap.matchMedia();

    mm.add({ desktop: DESKTOP, motion: MOTION_OK }, (ctx) => {
        const { desktop, motion } = ctx.conditions;
        let cleanup = null;

        if (desktop && nav) cleanup = sidebarIndicator(nav, from, motion, ctx);

        // Klik menu di HP/tablet: tandai juga supaya isi halaman berikutnya muncul halus
        const onMobileClick = (e) => {
            const link = e.target.closest('a.sb-link');
            if (link && isPlainNav(e, link)) writeNavFrom({ top: null });
        };
        if (!desktop && nav) nav.addEventListener('click', onMobileClick);

        return () => {
            if (cleanup) cleanup();
            if (nav) nav.removeEventListener('click', onMobileClick);
        };
    });

    // Isi halaman muncul halus (hanya sekali, saat datang dari menu).
    // Sengaja memakai opacity, bukan autoAlpha: autoAlpha menyetel visibility:hidden yang membuat
    // kotak scan tidak bisa difokus selama animasi berjalan.
    const entering = main && html.classList.contains('pt-enter');
    if (entering) {
        mm.add(MOTION_OK, () => {
            gsap.fromTo(pageTargets(main), { opacity: 0, y: 10 }, {
                opacity: 1,
                y: 0,
                duration: 0.32,
                stagger: { amount: 0.12 },
                clearProps: 'opacity,transform',
            });
        });
        html.classList.remove('pt-enter');
    }
}
