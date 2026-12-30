(() => {
    const sidebar = document.getElementById('aw-navigation');
    const toggle = document.getElementById('aw-navigation-toggle');
    if (!sidebar || !toggle) return;
    const closeButton = document.getElementById('an-close');
    const backdrop = document.getElementById('an-backdrop');
    const search = document.getElementById('an-search');
    const links = [...sidebar.querySelectorAll('.aw-nav-group a')];
    const groups = [...sidebar.querySelectorAll('.aw-nav-group')];
    const narrow = matchMedia('(max-width: 992px)');
    const storageKey = 'homevlad-admin-sidebar';
    let compact = false;
    let open = false;
    try { compact = localStorage.getItem(storageKey) === 'compact'; } catch {}
    const tooltip = document.createElement('div');
    tooltip.className = 'an-tooltip';
    tooltip.id = 'an-tooltip';
    tooltip.role = 'tooltip';
    tooltip.hidden = true;
    document.body.append(tooltip);
    const content = [...document.body.children].filter(element => ![sidebar,backdrop,tooltip].includes(element) && !['SCRIPT','LINK','STYLE'].includes(element.tagName));
    function render() {
        const modal = narrow.matches && open;
        document.body.dataset.adminSidebar = narrow.matches ? (open ? 'open' : 'closed') : (compact ? 'compact' : 'full');
        document.body.classList.toggle('admin-drawer-open', modal);
        const expanded = narrow.matches ? open : !compact;
        toggle.setAttribute('aria-expanded', String(expanded));
        toggle.setAttribute('aria-label', narrow.matches ? (open ? 'Закрыть меню' : 'Открыть меню') : (compact ? 'Развернуть меню' : 'Свернуть меню'));
        toggle.title = toggle.getAttribute('aria-label');
        sidebar.inert = narrow.matches && !open;
        if (modal) { sidebar.setAttribute('role','dialog'); sidebar.setAttribute('aria-modal','true'); }
        else { sidebar.removeAttribute('role'); sidebar.removeAttribute('aria-modal'); }
        backdrop.hidden = !modal;
        content.forEach(element => { element.inert = modal; });
        tooltip.hidden = true;
    }
    function filter() {
        const query = search.value.trim().toLocaleLowerCase('ru-RU');
        links.forEach(link => { link.hidden = !link.textContent.toLocaleLowerCase('ru-RU').includes(query); });
        groups.forEach(group => { group.hidden = ![...group.querySelectorAll('a')].some(link => !link.hidden); });
        document.getElementById('an-empty').hidden = links.some(link => !link.hidden);
        sidebar.dispatchEvent(new Event("sidebar-filter"));
    }
    function close() { open = false; render(); toggle.focus(); }
    function revealSearch() {
        const opening = narrow.matches && !open;
        if (narrow.matches) open = true;
        else compact = false;
        render();
        if (opening) search.focus();
    }
    toggle.addEventListener('click', () => {
        search.value = ''; filter();
        if (narrow.matches) { open = !open; render(); if (open) closeButton.focus(); }
        else { compact = !compact; try { localStorage.setItem(storageKey,compact ? 'compact' : 'full'); } catch {} render(); }
    });
    closeButton.addEventListener('click', close);
    backdrop.addEventListener('click', close);
    narrow.addEventListener('change', () => { open = false; render(); });
    search.addEventListener('input', () => { filter(); if (search.value) revealSearch(); });
    search.addEventListener('keydown', event => {
        if (event.key === 'Enter') links.find(link => !link.hidden)?.click();
        if (event.key === 'Escape' && search.value) { event.stopPropagation(); search.value = ''; filter(); }
    });
    document.addEventListener('keydown', event => {
        if (event.key === '/' && !event.ctrlKey && !event.metaKey && !event.altKey && !event.target.closest('input,textarea,select,[contenteditable="true"]')) {
            event.preventDefault(); revealSearch(); search.focus();
        }
        if (event.key === 'Escape' && narrow.matches && open) close();
    });
    sidebar.addEventListener('keydown', event => {
        if (event.key !== 'Tab' || !narrow.matches || !open) return;
        const controls = [...sidebar.querySelectorAll('a[href],button,input')].filter(element => element.getClientRects().length && !element.disabled);
        const first = controls[0], last = controls.at(-1);
        if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
    });
    sidebar.querySelectorAll('[data-tooltip]').forEach(link => {
        if (!link.hasAttribute('aria-label')) link.setAttribute('aria-label',link.dataset.tooltip);
        const show = () => {
            if (!compact || narrow.matches) return;
            tooltip.textContent = link.dataset.tooltip; tooltip.hidden = false;
            const box = link.getBoundingClientRect();
            tooltip.style.left = box.right + 12 + 'px';
            tooltip.style.top = Math.max(8,Math.min(innerHeight-tooltip.offsetHeight-8,box.top+(box.height-tooltip.offsetHeight)/2)) + 'px';
            link.setAttribute('aria-describedby',tooltip.id);
        };
        const hide = () => { tooltip.hidden = true; link.removeAttribute('aria-describedby'); };
        link.addEventListener('mouseenter',show); link.addEventListener('focus',show);
        link.addEventListener('mouseleave',hide); link.addEventListener('blur',hide);
    });
    sidebar.querySelector('.an-scroll').addEventListener('scroll', () => { tooltip.hidden = true; });
    render();
    const active = sidebar.querySelector('[aria-current="page"]');
    if (active && !narrow.matches) active.scrollIntoView({block:'nearest'});
    fetch('/admin/ajax/get_sidebar_stats.php',{headers:{Accept:'application/json'}})
        .then(response => response.ok ? response.json() : null)
        .then(data => {
            if (!data?.success) return;
            for (const element of sidebar.querySelectorAll('[data-an-stat]')) {
                const value = data[element.dataset.anStat];
                if (!Number.isSafeInteger(value) || value < 0) continue;
                element.textContent = new Intl.NumberFormat('ru-RU').format(value);
                if (element.classList.contains('an-count')) {
                    element.hidden = value === 0;
                    element.setAttribute('aria-label','Открытых тикетов: '+value);
                }
            }
        }).catch(() => {});
})();
