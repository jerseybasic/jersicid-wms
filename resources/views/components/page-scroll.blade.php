<script>
    (function () {
        var main = document.getElementById('main-content');
        if (!main || !document.querySelector('[data-keep-scroll]')) return;
        var key = 'page-scroll';

        function save() {
            try {
                sessionStorage.setItem(key, JSON.stringify({ path: location.pathname, top: main.scrollTop, at: Date.now() }));
            } catch (e) {}
        }

        var saved = null;
        try {
            saved = JSON.parse(sessionStorage.getItem(key) || 'null');
            sessionStorage.removeItem(key);
        } catch (e) {}

        var restoreTo = saved && saved.path === location.pathname && Date.now() - saved.at < 30 * 60 * 1000
            && !document.querySelector('[data-scroll-top]') ? saved.top : null;

        function restore() {
            if (restoreTo !== null) main.scrollTop = restoreTo;
        }

        restore();
        if (window.Alpine) {
            requestAnimationFrame(restore);
        } else {
            document.addEventListener('alpine:initialized', function () { requestAnimationFrame(restore); });
        }

        window.addEventListener('pagehide', save);
        document.addEventListener('submit', save, true);
    })();
</script>
