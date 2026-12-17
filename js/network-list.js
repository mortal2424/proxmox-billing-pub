for (const card of document.querySelectorAll('[data-vpn-card]')) {
    const row = card.querySelector('.net-item');
    const actions = document.createElement('div');
    actions.className = 'net-fast';
    for (const [selector, text, icon] of [['.vpn-attach','Подключить ВМ','desktop'],['.vpn-edit','Ноды','server']]) {
        const panel = row.querySelector(selector);
        if (!panel) continue;
        if (selector === '.vpn-attach') actions.classList.add('has-attach');
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'pn-button pn-secondary';
        const glyph = document.createElement('i');
        glyph.className = 'fas fa-' + icon;
        glyph.setAttribute('aria-hidden','true');
        button.append(glyph, text);
        panel.id = row.id + '-' + icon;
        button.setAttribute('aria-controls',panel.id);
        const sync = () => button.setAttribute('aria-expanded',String(row.open && panel.open));
        row.addEventListener('toggle',sync);
        panel.addEventListener('toggle',sync);
        sync();
        button.addEventListener('click', () => {
            panel.open = !(row.open && panel.open);
            row.open = true;
            if (panel.open) (panel.querySelector('select') || panel.querySelector('summary')).focus();
        });
        actions.append(button);
    }
    row.before(actions);
}
const networkMenu = document.querySelector('.net-new');
if (networkMenu) {
    document.addEventListener('click', event => {
        if (networkMenu.open && !networkMenu.contains(event.target)) networkMenu.open = false;
    });
    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || !networkMenu.open || event.defaultPrevented) return;
        networkMenu.open = false;
        networkMenu.querySelector('summary').focus();
    });
}
function revealNetwork() {
    const target = document.getElementById(location.hash.slice(1));
    if (!target?.closest('.private-networks')) return;
    for (let el = target; el; el = el.parentElement) {
        if (el.matches('details')) el.open = true;
    }
    target.scrollIntoView({block:'center'});
}
window.addEventListener('hashchange', revealNetwork);
revealNetwork();
