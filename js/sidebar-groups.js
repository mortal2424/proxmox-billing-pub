(() => {
    for (const sidebar of document.querySelectorAll('#portal-sidebar, #aw-navigation')) {
        const search = sidebar.querySelector('#portal-menu-search, #an-search');
        if (!search) continue;
        const groups = sidebar.querySelectorAll('.portal-nav-group, .aw-nav-group');
        for (const group of groups) {
            const heading = group.querySelector(':scope > h2, :scope > strong');
            if (!heading || heading.querySelector('button')) continue;
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'sidebar-group-toggle';
            button.textContent = heading.textContent.trim();
            const key = 'homevlad:group:' + sidebar.id + ':' + button.textContent;
            let expanded = group === groups[0] || !!group.querySelector('a[aria-current]');
            try {
                const value = localStorage.getItem(key);
                if (value !== null) expanded = value === 'open';
            } catch {}
            function render() {
                const searching = search.value.trim() !== '';
                button.disabled = searching;
                button.setAttribute('aria-expanded', String(searching || expanded));
                group.classList.toggle('sidebar-folded', !searching && !expanded);
            }
            button.addEventListener('click', () => {
                expanded = !expanded;
                try { localStorage.setItem(key, expanded ? 'open' : 'closed'); } catch {}
                render();
            });
            heading.replaceChildren(button);
            sidebar.addEventListener('sidebar-filter', render);
            render();
        }
    }
})();
