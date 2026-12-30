(() => {
    const sidebar = document.getElementById('portal-sidebar');
    const toggle = document.getElementById('portal-sidebar-toggle');
    if (!sidebar || !toggle) return;
    const closeButton = document.getElementById('portal-sidebar-close');
    const backdrop = document.getElementById('portal-sidebar-backdrop');
    const search = document.getElementById('portal-menu-search');
    const links = [...sidebar.querySelectorAll('[data-portal-link]')];
    const groups = [...sidebar.querySelectorAll('.portal-nav-group')];
    const createResource = sidebar.querySelector('.portal-create-resource');
    if (createResource) createResource.setAttribute('aria-label', 'Создать ресурсы');
    if (createResource) createResource.dataset.tooltip = createResource.title || 'Создать ресурсы';
    const narrow = matchMedia('(max-width: 992px)');
    const key = 'homevlad-portal-sidebar';
    let compact = false;
    let open = false;
    try { compact = localStorage.getItem(key) === 'compact'; } catch {}
    const tooltip = document.createElement('div');
    tooltip.className = 'portal-nav-tooltip';
    tooltip.id = 'portal-nav-tooltip';
    tooltip.role = 'tooltip';
    tooltip.hidden = true;
    document.body.append(tooltip);

    function filter() {
        const query = search.value.trim().toLocaleLowerCase('ru-RU');
        links.forEach(link => { link.hidden = !link.textContent.toLocaleLowerCase('ru-RU').includes(query); });
        groups.forEach(group => { group.hidden = ![...group.querySelectorAll('[data-portal-link]')].some(link => !link.hidden); });
        document.getElementById('portal-menu-empty').hidden = links.some(link => !link.hidden);
        sidebar.dispatchEvent(new Event("sidebar-filter"));
    }
    function render() {
        const modal = narrow.matches && open;
        const expanded = narrow.matches ? open : !compact;
        document.body.dataset.portalSidebar = narrow.matches ? (open ? 'open' : 'closed') : (compact ? 'compact' : 'full');
        document.body.classList.toggle('portal-drawer-open', modal);
        toggle.setAttribute('aria-expanded', String(expanded));
        const label = narrow.matches ? (open ? 'Закрыть меню' : 'Открыть меню') : (compact ? 'Развернуть меню' : 'Свернуть меню');
        toggle.setAttribute('aria-label', label);
        toggle.title = label;
        sidebar.inert = narrow.matches && !open;
        if (modal) { sidebar.setAttribute('role', 'dialog'); sidebar.setAttribute('aria-modal', 'true'); }
        else { sidebar.removeAttribute('role'); sidebar.removeAttribute('aria-modal'); }
        backdrop.hidden = !modal;
        document.querySelector('.portal-header').inert = modal;
        for (const content of document.querySelectorAll('.workspace-layout > :not(#portal-sidebar):not(#portal-sidebar-backdrop)')) content.inert = modal;
        tooltip.hidden = true;
    }
    function close() {
        open = false;
        render();
        toggle.focus();
    }
    toggle.addEventListener('click', () => {
        search.value = '';
        filter();
        if (narrow.matches) { open = !open; render(); if (open) closeButton.focus(); }
        else {
            compact = !compact;
            try { localStorage.setItem(key, compact ? 'compact' : 'full'); } catch {}
            render();
        }
    });
    closeButton.addEventListener('click', close);
    backdrop.addEventListener('click', close);
    narrow.addEventListener('change', () => { open = false; render(); });
    search.addEventListener('input', filter);
    search.addEventListener('keydown', event => {
        if (event.key === 'Enter') links.find(link => !link.hidden)?.click();
        if (event.key === 'Escape' && search.value) { event.stopPropagation(); search.value = ''; filter(); }
    });
    document.addEventListener('keydown', event => {
        if (event.key === '/' && !event.ctrlKey && !event.metaKey && !event.altKey && !event.target.closest('input,textarea,select,[contenteditable="true"]')) {
            event.preventDefault();
            if (narrow.matches) open = true;
            else {
                compact = false;
                try { localStorage.setItem(key, 'full'); } catch {}
            }
            render();
            search.focus();
        }
        if (event.key === 'Escape' && narrow.matches && open) close();
    });
    sidebar.addEventListener('keydown', event => {
        if (event.key !== 'Tab' || !narrow.matches || !open) return;
        const controls = [...sidebar.querySelectorAll('a[href],button,input,[tabindex="0"]')].filter(element => element.getClientRects().length && !element.disabled);
        const first = controls[0];
        const last = controls.at(-1);
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    });
    [...links, createResource].filter(Boolean).forEach(link => {
        const showTooltip = () => {
            if (!compact || narrow.matches) return;
            tooltip.textContent = link.dataset.tooltip;
            tooltip.hidden = false;
            const box = link.getBoundingClientRect();
            tooltip.style.left = box.right + 12 + 'px';
            tooltip.style.top = Math.max(8, Math.min(innerHeight - tooltip.offsetHeight - 8, box.top + (box.height - tooltip.offsetHeight) / 2)) + 'px';
        };
        link.addEventListener('mouseenter', showTooltip);
        link.addEventListener('focus', showTooltip);
        link.addEventListener('mouseleave', () => { tooltip.hidden = true; });
        link.addEventListener('blur', () => { tooltip.hidden = true; });
    });
    sidebar.querySelector('.portal-sidebar-scroll').addEventListener('scroll', () => { tooltip.hidden = true; });
    render();
})();
