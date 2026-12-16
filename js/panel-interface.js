(() => {
    const transition = /([?&])__panel_interface=(?:classic|new)(&?)/;
    if (transition.test(location.search)) {
        const search = location.search.replace(transition, (_, start, next) => next ? start : '').replace(/^&/, '?');
        history.replaceState(history.state, '', location.pathname + search + location.hash);
    }

    document.addEventListener('click', event => {
        const button = event.target.closest('button[data-interface-choice]');
        if (!button || button.getAttribute('aria-pressed') === 'true') return;

        const name = button.closest('[data-interface-cookie]')?.dataset.interfaceCookie;
        const choice = button.dataset.interfaceChoice;
        if (!/^homevlad_interface_(customer|admin)_[1-9][0-9]*$/.test(name) ||
            !['new', 'classic'].includes(choice)) return;

        const secure = location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = name + '=' + choice + '; Path=/; Max-Age=31536000; SameSite=Lax' + secure;
        if (!document.cookie.split(/;\s*/).includes(name + '=' + choice)) {
            const status = button.closest('[data-interface-cookie]').querySelector('[role="status"]');
            status.textContent = 'Разрешите cookie для сохранения вида интерфейса.';
            return;
        }
        // A query marker forces a GET even on pages with a fragment or after
        // a POST. Remove it on the next page without changing any filter.
        const separator = location.search ? '&' : '?';
        location.replace(location.pathname + location.search + separator + '__panel_interface=' + choice + location.hash);
    }, {capture: true});

    if (document.documentElement.dataset.panelInterface !== 'new') return;

    const root = document.documentElement;

    function updateChartColors() {
        if (!window.Chart?.instances) return;
        const css = getComputedStyle(root);
        const ink = css.getPropertyValue('--ui-muted').trim();
        const line = css.getPropertyValue('--ui-line').trim();
        for (const chart of Object.values(window.Chart.instances)) {
            chart.options.color = ink;
            if (chart.options.plugins?.legend?.labels) chart.options.plugins.legend.labels.color = ink;
            for (const scale of Object.values(chart.options.scales || {})) {
                if (scale.ticks) scale.ticks.color = ink;
                if (scale.grid) scale.grid.color = line;
            }
            chart.update('none');
        }
    }

    function applyPalette(palette) {
        root.dataset.panelPalette = palette;
        const dark = palette === 'midnight';
        root.dataset.theme = dark ? 'dark' : 'light';
        document.body.classList.toggle('dark-theme', dark);
        document.querySelectorAll('[data-palette-choice]').forEach(button => {
            button.setAttribute('aria-pressed', String(button.dataset.paletteChoice === palette));
        });
        updateChartColors();
    }

    const applySavedPalette = () => applyPalette(root.dataset.panelPalette);
    applySavedPalette();
    document.addEventListener('DOMContentLoaded', applySavedPalette, {once: true});
    window.addEventListener('load', applySavedPalette, {once: true});

    document.addEventListener('click', event => {
        const button = event.target.closest('button[data-palette-choice]');
        if (!button || button.getAttribute('aria-pressed') === 'true') return;
        const group = button.closest('[data-palette-cookie]');
        const {paletteCookie} = group.dataset;
        const {paletteChoice} = button.dataset;
        if (!/^homevlad_interface_(customer|admin)_[1-9][0-9]*_palette$/.test(paletteCookie) ||
            !['mint', 'midnight', 'cloud'].includes(paletteChoice)) return;

        const pair = paletteCookie + '=' + paletteChoice;
        const secure = location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = pair + '; Path=/; Max-Age=31536000; SameSite=Lax' + secure;
        group.querySelector('[role="status"]').textContent = document.cookie.split(/;\s*/).includes(pair)
            ? '' : 'Разрешите cookie, чтобы тема сохранилась после обновления страницы.';
        applyPalette(paletteChoice);
    }, {capture: true});

    const sections = document.getElementById('interface-all-sections');
    const sectionButton = document.querySelector('[data-open-interface-sections]');
    if (sections && sectionButton) {
        function openSections() {
            if (sections.open) return;
            sections.showModal();
            sections.querySelector('input[type="search"]')?.focus();
        }
        sectionButton.addEventListener('click', openSections);
        sections.addEventListener('close', () => sectionButton.focus());
        sections.addEventListener('click', event => {
            if (event.target === sections) {
                const bounds = sections.getBoundingClientRect();
                if (event.clientX < bounds.left || event.clientX > bounds.right ||
                    event.clientY < bounds.top || event.clientY > bounds.bottom) sections.close();
            }
        });
        document.addEventListener('keydown', event => {
            if (event.key !== '/' || event.repeat || event.ctrlKey || event.metaKey || event.altKey ||
                event.target.closest('input, textarea, select, [contenteditable], dialog[open]')) return;
            event.preventDefault();
            event.stopImmediatePropagation();
            openSections();
        }, {capture: true});
    }


    // Tables added by existing filters and requests need the same scroll
    // affordance as the initial server-rendered rows. Leave tables in their
    // original DOM position when an existing wrapper handles overflow.
    const content = document.querySelector('main, #main-content, .main-content, .dashboard-wrapper, .admin-content, .content-wrapper');
    if (!content) return;

    function prepareTables() {
        for (const table of content.querySelectorAll('table')) {
            if (table.closest('[data-interface-table]')) continue;
            let container = table.parentElement;
            if (!container.matches('.table-responsive, .table-container, .table-wrapper, [class*="table-scroll"], [class*="table-wrap"]')) {
                // We use a scroll wrapper only for plain content tables.
                // Existing enhanced tables must keep their layout and parent.
                if (table.closest('.dataTables_wrapper, .dt-container') || container.matches('thead, tbody, tr, td, th')) continue;
                container = document.createElement('div');
                table.before(container);
                container.append(table);
            }
            container.dataset.interfaceTable = '';
            container.setAttribute('tabindex', '0');
            if (!container.hasAttribute('role')) container.setAttribute('role', 'region');
            if (!container.hasAttribute('aria-label') && !container.hasAttribute('aria-labelledby')) {
                container.setAttribute('aria-label', table.caption?.textContent.trim() || 'Таблица с горизонтальной прокруткой');
            }
        }
    }

    prepareTables();
    let pending = false;
    new MutationObserver(mutations => {
        if (pending || !mutations.some(mutation => [...mutation.addedNodes].some(
            node => node.nodeType === Node.ELEMENT_NODE && (node.matches('table') || node.querySelector('table'))
        ))) return;
        pending = true;
        requestAnimationFrame(() => {
            pending = false;
            prepareTables();
        });
    }).observe(content, {childList: true, subtree: true});
})();
