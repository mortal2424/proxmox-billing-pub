document.querySelectorAll('form[data-confirm]').forEach(form => form.addEventListener('submit', event => {
    if (!window.confirm(form.dataset.confirm)) event.preventDefault();
}));
document.querySelectorAll('.private-networks form').forEach(form => form.addEventListener('submit', event => {
    if (event.defaultPrevented) return;
    const button = event.submitter;
    if (button) { button.disabled = true; button.textContent = 'Выполняется…'; }
}));

document.querySelectorAll('[data-vpn-create]').forEach(form => {
    const submit = form.querySelector('button[type="submit"], button:not([type])');
    if (!submit || submit.disabled) return;
    const update = () => {
        const zones = new Set(Array.from(form.querySelectorAll('[data-zone]:checked'), field => field.dataset.zone));
        submit.disabled = zones.size < 2;
    };
    form.addEventListener('change', update);
    update();
});
