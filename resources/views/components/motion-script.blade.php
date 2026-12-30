<script>
    (function () {
        var html = document.documentElement;
        var w = window.innerWidth;
        var open = w >= 1280;
        if (w < 1024) {
            open = false;
        } else {
            try { var saved = localStorage.getItem('sidebar-open'); if (saved !== null) open = saved === '1'; } catch (e) {}
        }
        html.setAttribute('data-sb', open ? 'open' : 'closed');

        var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        var from = null;
        try { from = JSON.parse(sessionStorage.getItem('nav-from') || 'null'); } catch (e) {}
        var crossDoc = 'CSSViewTransitionRule' in window;
        if (!reduce && !crossDoc && from && from.path !== location.pathname && Date.now() - from.at < 10000) {
            html.classList.add('pt-enter');
            setTimeout(function () { html.classList.remove('pt-enter'); }, 800);
        }
    })();
</script>
