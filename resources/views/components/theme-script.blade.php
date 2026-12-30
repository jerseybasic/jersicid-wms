<script>
    (function () {
        var mode = 'system';
        try { mode = localStorage.getItem('theme') || 'system'; } catch (e) {}
        var dark = mode === 'dark' || (mode !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
        var html = document.documentElement;
        html.classList.remove('dark', 'light');
        html.classList.add(dark ? 'dark' : 'light');
        html.style.colorScheme = dark ? 'dark' : 'light';
        html.setAttribute('data-tm', mode);
        try { if (localStorage.getItem('table-dense') === '1') html.classList.add('table-dense'); } catch (e) {}
    })();
</script>
