(() => {
    const box = document.querySelector('.cabinet-search');
    const links = [...document.querySelectorAll('#portal-sidebar a[data-portal-link][title]')];
    if (!box || !links.length) return;
    const input = box.querySelector('input');
    const list = box.querySelector('#cabinet-results');
    if (/Mac/.test(navigator.platform)) box.querySelector('kbd').textContent = '⌘ K';
    box.hidden = false;
    function show() {
        const query = input.value.trim().toLowerCase();
        list.replaceChildren();
        for (const link of links) {
            if (!link.title.toLowerCase().includes(query)) continue;
            const item = document.createElement('a');
            item.href = link.href;
            item.textContent = link.title;
            list.append(item);
        }
        if (!list.childElementCount) list.textContent = 'Раздел не найден';
        list.hidden = false;
    }
    input.addEventListener('input', show);
    input.addEventListener('focus', show);
    input.addEventListener('click', show);
    box.addEventListener('focusout', e => {
        if (!box.contains(e.relatedTarget)) list.hidden = true;
    });
    box.addEventListener('keydown', e => {
        if (e.key === 'Escape') {
            input.focus();
            list.hidden = true;
        }
        if (e.key === 'Enter' && e.target === input && !list.hidden) list.firstElementChild?.click();
        if (['ArrowDown','ArrowUp'].includes(e.key)) {
            e.preventDefault();
            if (list.hidden) show();
            if (e.target === input) list.firstElementChild?.focus();
            else if (e.key === 'ArrowDown') e.target.nextElementSibling?.focus();
            else (e.target.previousElementSibling || input).focus();
        }
    });
    document.addEventListener('keydown', e => {
        if ((e.ctrlKey || e.metaKey) && e.code === 'KeyK' && box.offsetWidth) {
            e.preventDefault();
            input.focus();
            input.select();
            show();
        }
    });
})();
