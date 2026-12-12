// ============================================
// PENCARIAN LANGSUNG DI SEMUA HALAMAN DAFTAR
// Kotak cari di form filter (name="search", "q", atau "cari", form method GET) langsung
// memperbarui daftar saat mengetik, tanpa perlu Enter atau tombol Cari.
// Pilihan filter lain di form yang sama (status, supplier, tanggal) juga langsung diterapkan.
//
// Yang diperbarui: elemen [data-live-results] di halaman (bisa lebih dari satu), atau, kalau
// halaman tidak menandainya, seluruh isi halaman. Kotak cari tetap fokus dan isinya tidak hilang.
// Matikan untuk satu form dengan atribut data-live-off.
// ============================================

const NAMES = ['search', 'q', 'cari'];
const DELAY = 300;

let timer = null;
let controller = null;
let lastUrl = null;

function liveForm(el) {
    const form = el?.form;
    if (!form || form.closest('[data-live-off]')) return null;
    if ((form.getAttribute('method') || 'get').toLowerCase() !== 'get') return null;
    if (form.getAttribute('target')) return null;
    const box = [...form.elements].find((f) => NAMES.includes(f.name) && f.matches('input[type=text], input[type=search], input:not([type])'));
    return box ? form : null;
}

function formUrl(form) {
    const url = new URL(form.getAttribute('action') || window.location.pathname, window.location.href);
    const params = new URLSearchParams();
    for (const [key, value] of new FormData(form)) {
        if (key === 'page' || key === '_token' || value === '') continue;
        params.append(key, value);
    }
    url.search = params.toString();
    return url.toString();
}

function regions(root) {
    const marked = [...root.querySelectorAll('[data-live-results]')];
    if (marked.length) return marked;
    const main = root.getElementById('main-content');
    return main && main.firstElementChild ? [main.firstElementChild] : [];
}

function setBusy(form, busy) {
    regions(document).forEach((el) => el.toggleAttribute('aria-busy', busy));
    form.querySelectorAll('[data-live-spinner]').forEach((el) => el.classList.toggle('hidden', !busy));
}

async function run(form) {
    const url = formUrl(form);
    if (url === lastUrl) return;
    lastUrl = url;

    if (controller) controller.abort();
    const mine = (controller = new AbortController());
    setBusy(form, true);

    try {
        const res = await fetch(url, { headers: { Accept: 'text/html', 'X-Live-Search': '1' }, signal: mine.signal, credentials: 'same-origin' });
        if (res.redirected && new URL(res.url).pathname !== new URL(url).pathname) {
            window.location = res.url; // mis. sesi habis: ikuti ke halaman login
            return;
        }
        if (!res.ok) throw new Error(res.status);
        const html = await res.text();
        if (mine !== controller) return;
        swap(new DOMParser().parseFromString(html, 'text/html'));
        history.replaceState(history.state, '', url);
    } catch (e) {
        if (e.name !== 'AbortError') lastUrl = null; // gagal: Enter tetap memuat halaman seperti biasa
    } finally {
        if (mine === controller) {
            controller = null;
            const current = document.activeElement?.form || form;
            if (current.isConnected) setBusy(current, false);
        }
    }
}

function swap(doc) {
    const oldRegions = regions(document);
    const newRegions = regions(doc);
    if (!oldRegions.length || oldRegions.length !== newRegions.length) {
        return;
    }

    // Simpan kotak yang sedang diketik supaya fokus, isi, dan posisi kursor tetap
    const active = document.activeElement;
    const keep = active && active.name && active.form
        ? { name: active.name, value: active.value, start: active.selectionStart, end: active.selectionEnd, action: active.form.getAttribute('action') }
        : null;

    oldRegions.forEach((el, i) => el.replaceWith(document.importNode(newRegions[i], true)));

    // Isi form di luar area yang diganti tidak berubah; yang di dalam area dikembalikan ke isi terbaru
    if (keep && !active.isConnected) {
        const field = [...document.querySelectorAll(`[name="${CSS.escape(keep.name)}"]`)]
            .find((f) => f.form && f.form.getAttribute('action') === keep.action);
        if (field) {
            field.value = keep.value;
            field.focus({ preventScroll: true });
            try { field.setSelectionRange(keep.start, keep.end); } catch (e) { /* select/date */ }
        }
    }
}

export function initLiveSearch() {
    document.addEventListener('input', (e) => {
        const el = e.target;
        if (!NAMES.includes(el.name)) return;
        const form = liveForm(el);
        if (!form) return;
        clearTimeout(timer);
        timer = setTimeout(() => run(form), DELAY);
    });

    // Filter lain di form yang sama (pilihan status, tanggal, jumlah per halaman)
    document.addEventListener('change', (e) => {
        const el = e.target;
        if (NAMES.includes(el.name) || !el.matches('select, input[type=date], input[type=checkbox], input[type=radio]')) return;
        const form = liveForm(el);
        if (!form) return;
        clearTimeout(timer);
        run(form);
    });

    // Enter: langsung tampilkan tanpa memuat ulang halaman
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!liveForm(form.elements[0])) return;
        // Tombol dengan nama/tujuan sendiri (mis. ekspor) tetap jalan seperti biasa
        if (e.submitter && (e.submitter.name || e.submitter.hasAttribute('formaction') || e.submitter.hasAttribute('formtarget'))) return;
        e.preventDefault();
        clearTimeout(timer);
        lastUrl = null;
        run(form);
    });
}
