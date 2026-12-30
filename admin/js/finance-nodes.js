(() => {
    const root = document.querySelector('#fo-nodes');
    const search = root.querySelector('input');
    const items = [...root.querySelectorAll('[data-node]')];
    const footer = root.querySelector('footer');
    const [prev, next] = footer.querySelectorAll('button');
    const size = 8;
    let start = 0;
    function render(offset) {
        const query = search.value.trim().toLowerCase();
        const matches = items.filter(item => item.dataset.node.toLowerCase().includes(query));
        start = offset;
        const visible = matches.slice(start, start + size);
        items.forEach(item => item.hidden = !visible.includes(item));
        prev.disabled = !start;
        next.disabled = start + size >= matches.length;
        prev.hidden = next.hidden = matches.length <= size;
        footer.hidden = matches.length > 0 && matches.length <= size;
        footer.querySelector('span').textContent = matches.length
            ? (start + 1) + '–' + (start + visible.length) + ' из ' + matches.length
            : 'Ноды не найдены';
    }
    search.hidden = items.length < 2;
    search.oninput = () => render(0);
    prev.onclick = () => render(start - size);
    next.onclick = () => render(start + size);
    render(0);
})();
