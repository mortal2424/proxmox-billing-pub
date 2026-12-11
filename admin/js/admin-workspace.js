(() => {
    const theme = document.getElementById('aw-theme');
    function setTheme(dark) {
        document.documentElement.dataset.theme = dark ? 'dark' : 'light';
        theme.setAttribute('aria-pressed', String(dark));
        theme.querySelector('i').className = dark ? 'fas fa-sun' : 'fas fa-moon';
    }
    setTheme(document.documentElement.dataset.theme === 'dark');
    theme.addEventListener('click', () => {
        setTheme(theme.getAttribute('aria-pressed') !== 'true');
        try { localStorage.setItem('theme', document.documentElement.dataset.theme); } catch {}
    });
    const nav = document.getElementById('aw-navigation');
    const toggle = document.getElementById('aw-navigation-toggle');
    if (!nav) toggle.hidden = true;
    const search = document.getElementById('aw-search');
    document.addEventListener('keydown', event => {
        if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            search.focus();
        }
    });
    if (document.body.classList.contains('admin-workspace-shell') && nav) {
        search.addEventListener('input', () => {
            const menuSearch = document.getElementById('an-search');
            menuSearch.value = search.value;
            menuSearch.dispatchEvent(new Event('input'));
        });
        search.addEventListener('keydown', event => {
            if (event.key === 'Enter') nav.querySelector('.aw-nav-group a:not([hidden])')?.click();
        });
    }
    if (document.body.classList.contains('dashboard-workspace')) {
        search.addEventListener('input', () => {
            const text = search.value.trim().toLocaleLowerCase('ru-RU');
            for (const item of document.querySelectorAll('[data-aw-searchable]')) {
                item.hidden = !item.textContent.toLocaleLowerCase('ru-RU').includes(text);
            }
        });
        for (const card of document.querySelectorAll('[data-aw-node]')) {
            fetch('/admin/get_node_vms.php?view=resources&node_id=' + encodeURIComponent(card.dataset.awNode))
                .then(response => response.ok ? response.json() : null)
                .then(data => {
                    if (data) card.querySelector('.aw-node-capacity').textContent =
                        data.threads + ' CPU · ' + Math.round(data.memoryTotal / 1073741824) + ' ГиБ';
                }).catch(() => {});
        }
    }
})();
