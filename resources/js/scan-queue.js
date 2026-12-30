const KEY = 'scan-queue';
const MAX = 300;
let flushing = false;

function read() {
    try {
        return JSON.parse(localStorage.getItem(KEY) || '[]');
    } catch (e) {
        return [];
    }
}

function write(items) {
    try {
        localStorage.setItem(KEY, JSON.stringify(items.slice(-MAX)));
    } catch (e) {}
    window.dispatchEvent(new CustomEvent('scan-queue-changed', { detail: { count: items.length } }));
}

export function newScanId() {
    if (window.crypto?.randomUUID) return window.crypto.randomUUID();
    return Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12);
}

export function count() {
    return read().length;
}

export function countFor(storageKey) {
    return read().filter((i) => i.key === storageKey).length;
}

export function add(item) {
    const items = read();
    items.push({ ...item, at: Date.now() });
    write(items);
}

async function send(item, bin) {
    const response = await fetch(item.url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
            'X-Scan-Id': item.id,
        },
        body: JSON.stringify({ code: item.code, bin_code: bin }),
    });
    const data = await response.json().catch(() => ({}));
    return data.message && data.ok !== undefined ? data : { ok: false, message: data.message || 'Scan gagal (' + response.status + ').' };
}

export async function flush() {
    if (flushing || !navigator.onLine) return;
    let items = read();
    if (!items.length) return;
    flushing = true;

    const bins = {};
    const results = [];
    try {
        while (items.length) {
            const item = items[0];
            const bin = item.key in bins ? bins[item.key] : item.bin;
            let result;
            try {
                result = await send(item, bin);
            } catch (e) {
                break;
            }
            let nextBin = bin;
            if (result.type === 'bin' && result.bin_code) nextBin = result.bin_code;
            if (result.ok && result.active_bin && nextBin) nextBin = result.active_bin;
            bins[item.key] = nextBin;
            results.push({ item, result });
            items = items.slice(1);
            write(items);
        }
    } finally {
        flushing = false;
    }

    if (!results.length) return;
    const failed = results.filter((r) => !r.result.ok);
    const sent = results.length - failed.length;
    let text = sent + ' scan yang tertunda sudah terkirim.';
    if (failed.length) {
        text += ' ' + failed.length + ' gagal: ' + failed.slice(0, 3).map((r) => r.item.code + ' (' + r.result.message + ')').join('; ');
    }
    window.toast?.(text, failed.length ? 'warning' : 'success');
    window.dispatchEvent(new CustomEvent('scan-queue-flushed', { detail: { results, bins } }));
}

export function initScanQueue() {
    window.scanQueue = { add, flush, count, countFor, newScanId };
    window.addEventListener('online', () => setTimeout(flush, 800));
    if (count()) setTimeout(flush, 1500);
}
