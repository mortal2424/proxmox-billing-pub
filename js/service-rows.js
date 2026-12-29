(() => {
    const page = document.querySelector('main.service-list');
    if (!page) return;
    const tools = page.querySelector('.sr-tools');
    for (const panel of page.querySelectorAll('details.sr-info, details.sr-create')) {
        const help = panel.classList.contains('sr-info');
        const summary = panel.querySelector('summary');
        const label = summary.textContent.trim();
        const button = document.createElement('button');
        button.type = 'button';
        button.className = help ? 'sr-help' : 'pn-button';
        button.setAttribute('aria-controls', panel.id);
        button.title = label;
        button.textContent = help ? '?' : label;
        if (help) button.setAttribute('aria-label', label);
        const sync = () => {
            button.setAttribute('aria-expanded', String(panel.open));
            if (!help) button.textContent = panel.open ? '× Закрыть форму' : '+ ' + label;
        };
        button.onclick = () => { panel.open = !panel.open; sync(); };
        panel.addEventListener('toggle', sync);
        panel.addEventListener('keydown', e => {
            if (e.key === 'Escape') {panel.open = false; button.focus();}
        });
        tools.append(button);
        summary.hidden = true;
        sync();
    }
})();
