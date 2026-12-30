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
            window.location = res.url;
            return;
        }
        if (!res.ok) throw new Error(res.status);
        const html = await res.text();
        if (mine !== controller) return;
        swap(new DOMParser().parseFromString(html, 'text/html'));
        history.replaceState(history.state, '', url);
    } catch (e) {
        if (e.name !== 'AbortError') lastUrl = null;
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

    const active = document.activeElement;
    const keep = active && active.name && active.form
        ? { name: active.name, value: active.value, start: active.selectionStart, end: active.selectionEnd, action: active.form.getAttribute('action') }
        : null;

    oldRegions.forEach((el, i) => el.replaceWith(document.importNode(newRegions[i], true)));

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

    document.addEventListener('change', (e) => {
        const el = e.target;
        if (NAMES.includes(el.name) || !el.matches('select, input[type=date], input[type=checkbox], input[type=radio]')) return;
        const form = liveForm(el);
        if (!form) return;
        clearTimeout(timer);
        run(form);
    });

    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!liveForm(form.elements[0])) return;
        if (e.submitter && (e.submitter.name || e.submitter.hasAttribute('formaction') || e.submitter.hasAttribute('formtarget'))) return;
        e.preventDefault();
        clearTimeout(timer);
        lastUrl = null;
        run(form);
    });
}
