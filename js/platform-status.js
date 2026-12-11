(() => {
    if (document.body.classList.contains('status-public')) {
        try { document.body.classList.toggle('dark-theme',(localStorage.getItem('homevlad-theme-choice') ?? localStorage.getItem('theme')) === 'dark'); } catch {}
    }
    const search = document.getElementById('ps-search');
    if (!search) return;
    const rows = [...document.querySelectorAll('[data-ps-node]')];
    search.addEventListener('input', () => {
        const query = search.value.trim().toLocaleLowerCase('ru-RU');
        rows.forEach(row => { row.hidden = !row.textContent.toLocaleLowerCase('ru-RU').includes(query); });
        document.getElementById('ps-empty').hidden = rows.some(row => !row.hidden);
    });
})();
