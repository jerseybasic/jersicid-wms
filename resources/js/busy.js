const SHOW_DELAY = 150;
const BUSY_TIMEOUT = 10000;

let bar = null;
let showTimer = null;
let stopTimer = null;

function ensureBar() {
    if (bar) return bar;
    bar = document.createElement('div');
    bar.className = 'nav-progress';
    bar.setAttribute('aria-hidden', 'true');
    document.body.appendChild(bar);
    return bar;
}

export function startProgress() {
    clearTimeout(showTimer);
    showTimer = setTimeout(() => {
        const el = ensureBar();
        el.classList.remove('is-done');
        void el.offsetWidth;
        el.classList.add('is-active');
    }, SHOW_DELAY);
    clearTimeout(stopTimer);
    stopTimer = setTimeout(stopProgress, BUSY_TIMEOUT);
}

export function stopProgress() {
    clearTimeout(showTimer);
    if (!bar || !bar.classList.contains('is-active')) return;
    bar.classList.add('is-done');
    setTimeout(() => bar && bar.classList.remove('is-active', 'is-done'), 250);
}

function setBusy(form, submitter) {
    form.dataset.busy = '1';
    const button = submitter && submitter.matches('button, input[type=submit]')
        ? submitter
        : form.querySelector('button[type=submit], button:not([type]), input[type=submit]');
    if (button && !button.hasAttribute('data-no-busy')) {
        button.classList.add('is-busy');
        button.setAttribute('aria-busy', 'true');
    }
    setTimeout(() => clearBusy(form), BUSY_TIMEOUT);
}

function clearBusy(form) {
    delete form.dataset.busy;
    form.querySelectorAll('.is-busy').forEach((b) => {
        b.classList.remove('is-busy');
        b.removeAttribute('aria-busy');
    });
}

function plainLinkClick(e) {
    if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return null;
    const link = e.target.closest('a[href]');
    if (!link || link.hasAttribute('download') || link.hasAttribute('data-no-busy')) return null;
    if (e.defaultPrevented && !link.classList.contains('sb-link')) return null;
    const href = link.getAttribute('href');
    if (href.startsWith('#') || href.startsWith('javascript:')) return null;
    if (/export|download|cetak|print/i.test(link.pathname + link.search)) return null;
    if (link.target && link.target !== '_self') return null;
    if (link.origin !== location.origin) return null;
    if (link.pathname === location.pathname && link.search === location.search && link.hash) return null;
    return link;
}

export function initBusy() {
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || form.hasAttribute('data-no-busy')) return;
        if (form.dataset.busy) {
            e.preventDefault();
            return;
        }
        if (e.defaultPrevented) return;
        const target = e.submitter?.getAttribute('formtarget') || form.getAttribute('target');
        if (target && target !== '_self') return;
        setBusy(form, e.submitter);
        startProgress();
    });

    document.addEventListener('click', (e) => {
        if (plainLinkClick(e)) startProgress();
    });

    window.addEventListener('pageshow', () => {
        stopProgress();
        document.querySelectorAll('form[data-busy]').forEach(clearBusy);
    });
}
