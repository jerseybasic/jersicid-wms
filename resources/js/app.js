import Alpine from 'alpinejs';
import { initMotion } from './motion.js';
import { initLiveSearch } from './live-search.js';
import { initBusy } from './busy.js';
import { initScanQueue } from './scan-queue.js';
import { initWorkPoll } from './work-poll.js';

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

darkQuery.addEventListener('change', () => {
    if (storedTheme() === 'system') applyTheme('system', true);
});
window.addEventListener('storage', (e) => {
    if (e.key === THEME_KEY) applyTheme(storedTheme(), true);
});


window.openCameraScan = (onCode, options) => import('./camera-scan.js').then((m) => m.openCameraScan(onCode, options));

window.loadCharts = () => import('./charts.js').then((m) => m.Chart);
window.passkey = () => import('./passkey.js');

window.Alpine = Alpine;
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

const passkeyAvailable = () => !!(window.isSecureContext && window.PublicKeyCredential);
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
            window.location.reload();
        } catch (e) {
            this.error = e.message;
            this.busy = false;
        }
    },
}));

Alpine.start();
initLiveSearch();
initBusy();
initScanQueue();
initWorkPoll();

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

requestAnimationFrame(() => initMotion());
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.sku-input').forEach(input => {
        input.addEventListener('input', function(e) {
            this.value = this.value.toUpperCase();
        });
    });

    document.querySelectorAll('input[name*="sku"]').forEach(input => {
        input.addEventListener('input', function(e) {
            this.value = this.value.toUpperCase();
        });
    });

    document.querySelectorAll('input[name*="SKU"], input[name*="sku"]').forEach(input => {
        input.addEventListener('input', function(e) {
            this.value = this.value.toUpperCase();
        });
    });
});
