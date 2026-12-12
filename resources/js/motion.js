// ============================================
// ANIMASI PINDAH MENU (GSAP)
// - Penanda menu aktif di sidebar (desktop) bergeser halus ke menu yang diklik,
//   langsung saat diklik (tidak menunggu server). Di halaman berikutnya penanda langsung diam
//   di menu aktif (tidak digeser ulang), warna teks mengikuti posisi penanda. Tanpa garis di tepi kanan.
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

// Lama geseran mengikuti jarak: dekat = cepat, jauh = sedikit lebih lama, tetap di 0,22-0,36 detik
// (skill GSAP Utils: fungsi mapRange + clamp yang dipakai ulang)
const slideDuration = gsap.utils.pipe(
    (px) => Math.abs(px),
    gsap.utils.mapRange(0, 600, 0.22, 0.36),
    gsap.utils.clamp(0.22, 0.36),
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

function sidebarIndicator(nav, animate, ctx) {
    const indicator = document.createElement('span');
    indicator.className = 'sb-indicator';
    indicator.setAttribute('aria-hidden', 'true');
    nav.prepend(indicator);

    const links = gsap.utils.toArray(nav.querySelectorAll('.sb-link'));
    let active = nav.querySelector('.sb-link.is-active');
    let baseTop = 0;

    const visible = (el) => !!(el && el.offsetParent);
    const offsetY = () => Number(gsap.getProperty(indicator, 'y')) || 0;

    // Warna teks mengikuti penanda dengan presisi: menu yang titik tengahnya sedang tertutup
    // penanda memakai teks gelap, yang lain teks terang. Jadi tidak ada teks terang di atas
    // penanda putih (atau teks gelap di atas biru) selama penanda bergeser.
    const paintCover = () => {
        const top = baseTop + offsetY();
        const bottom = top + indicator.offsetHeight;
        const hidden = indicator.style.visibility === 'hidden';
        links.forEach((link) => {
            const mid = link.offsetTop + link.offsetHeight / 2;
            link.classList.toggle('on-ind', !hidden && link.offsetParent !== null && mid > top && mid < bottom);
        });
    };

    // Letakkan penanda tepat di menu aktif (posisi dasar, tanpa geseran)
    const place = () => {
        if (!visible(active)) {
            indicator.style.visibility = 'hidden';
        } else {
            baseTop = active.offsetTop;
            indicator.style.visibility = '';
            indicator.style.top = `${baseTop}px`;
            indicator.style.height = `${active.offsetHeight}px`;
        }
        paintCover();
    };

    // Halaman baru: penanda langsung di menu aktif, sama persis dengan posisi tab bawaan,
    // jadi tidak ada lompatan atau geseran ulang saat halaman selesai dimuat.
    place();
    document.documentElement.classList.add('sb-ind');

    // Judul grup muncul/hilang saat sidebar dibuka/diringkas atau saat cari menu: posisi ikut menyesuaikan
    const ro = new ResizeObserver(() => {
        if (!gsap.isTweening(indicator)) place();
    });
    nav.querySelectorAll(':scope > div').forEach((g) => ro.observe(g));

    // Tween dari klik didaftarkan ke context matchMedia (ctx.add dengan nama; tanpa nama
    // fungsinya langsung dijalankan) supaya ikut dibersihkan saat layar berubah ke HP
    // atau setelan "kurangi gerakan" dinyalakan.
    const onClick = ctx.add('sidebarClick', (e) => {
        const link = e.target.closest('a.sb-link');
        if (!link || !isPlainNav(e, link)) return;
        writeNavFrom({});
        if (link === active) return;

        const from = visible(active) ? baseTop + offsetY() : null;
        if (active) active.classList.remove('is-active');
        link.classList.add('is-active');
        active = link;

        gsap.killTweensOf(indicator);
        gsap.set(indicator, { y: 0 });
        place();
        if (animate && from !== null) {
            // Pindah halaman ditahan sebentar (sampai ~55% geseran, maks. 0,2 detik) supaya geseran
            // terlihat utuh walau server cepat. Sisa geseran tetap berjalan selama halaman baru dimuat,
            // dan halaman baru menampilkan penanda tepat di menu aktif, jadi tidak ada lompatan.
            e.preventDefault();
            const href = link.href;
            let gone = false;
            const go = () => {
                if (gone) return;
                gone = true;
                window.location.assign(href);
            };
            const delta = from - baseTop;
            gsap.fromTo(indicator, { y: delta }, {
                y: 0,
                duration: slideDuration(delta),
                ease: 'power2.out',
                onUpdate() {
                    paintCover();
                    if (this.progress() >= 0.55) go();
                },
                onComplete() {
                    paintCover();
                    go();
                },
            });
            setTimeout(go, 200); // cadangan bila animasi terhenti
            paintCover();
        }
    });

    nav.addEventListener('click', onClick);

    return () => {
        nav.removeEventListener('click', onClick);
        ro.disconnect();
        links.forEach((link) => link.classList.remove('on-ind'));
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
    readNavFrom(); // dipakai sekali oleh <x-motion-script>; hapus supaya tidak terbawa ke halaman lain
    const mm = gsap.matchMedia();

    mm.add({ desktop: DESKTOP, motion: MOTION_OK }, (ctx) => {
        const { desktop, motion } = ctx.conditions;
        let cleanup = null;

        if (desktop && nav) cleanup = sidebarIndicator(nav, motion, ctx);

        // Klik menu di HP/tablet: tandai juga supaya isi halaman berikutnya muncul halus
        const onMobileClick = (e) => {
            const link = e.target.closest('a.sb-link');
            if (link && isPlainNav(e, link)) writeNavFrom({});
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
