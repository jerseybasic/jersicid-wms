import { gsap } from 'gsap';

gsap.defaults({ duration: 0.3, ease: 'power2.out' });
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
    const paintCover = () => {
        const top = baseTop + offsetY();
        const bottom = top + indicator.offsetHeight;
        const hidden = indicator.style.visibility === 'hidden';
        links.forEach((link) => {
            const mid = link.offsetTop + link.offsetHeight / 2;
            link.classList.toggle('on-ind', !hidden && link.offsetParent !== null && mid > top && mid < bottom);
        });
    };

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

    place();
    document.documentElement.classList.add('sb-ind');

    const ro = new ResizeObserver(() => {
        if (!gsap.isTweening(indicator)) place();
    });
    nav.querySelectorAll(':scope > div').forEach((g) => ro.observe(g));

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
            setTimeout(go, 200);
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
    readNavFrom();
    const mm = gsap.matchMedia();

    mm.add({ desktop: DESKTOP, motion: MOTION_OK }, (ctx) => {
        const { desktop, motion } = ctx.conditions;
        let cleanup = null;

        if (desktop && nav) cleanup = sidebarIndicator(nav, motion, ctx);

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
