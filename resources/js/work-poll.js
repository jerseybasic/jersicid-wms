
const EVERY = 60_000;

export function initWorkPoll() {
    const list = document.querySelector('[data-work-list][data-work-poll]');
    if (!list) return;
    const url = list.dataset.workPoll;
    const badgeSlot = document.querySelector('[data-work-badge-slot]');
    const readTotal = () => parseInt(badgeSlot?.textContent.trim().replace('+', '') || '0', 10) || 0;

    let last = Date.now();
    let timer = null;
    let busy = false;

    async function refresh() {
        if (busy || document.visibilityState !== 'visible' || !navigator.onLine) return;
        busy = true;
        last = Date.now();
        try {
            const withQueue = !!document.querySelector('[data-work-queue]');
            const res = await fetch(url + (withQueue ? '?queue=1' : ''), {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (res.status === 401 || res.status === 419) return stop();
            if (!res.ok) return;
            const data = await res.json();
            const before = readTotal();
            if (badgeSlot && badgeSlot.innerHTML.trim() !== data.badge.trim()) badgeSlot.innerHTML = data.badge;
            list.innerHTML = data.list;
            const queue = document.querySelector('[data-work-queue]');
            if (queue && data.queue) {
                const tpl = document.createElement('template');
                tpl.innerHTML = data.queue.trim();
                if (tpl.content.firstElementChild) queue.replaceWith(tpl.content.firstElementChild);
            }
            if (data.total > before) {
                const bell = badgeSlot?.closest('button');
                bell?.classList.remove('bell-ring');
                void bell?.offsetWidth;
                bell?.classList.add('bell-ring');
            }
        } catch {
        } finally {
            busy = false;
        }
    }

    function start() {
        if (!timer) timer = setInterval(refresh, EVERY);
    }
    function stop() {
        clearInterval(timer);
        timer = null;
    }

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            if (Date.now() - last >= EVERY) refresh();
            start();
        } else {
            stop();
        }
    });
    window.addEventListener('online', () => Date.now() - last >= EVERY && refresh());
    window.workPoll = refresh;
    if (document.visibilityState === 'visible') start();
}
