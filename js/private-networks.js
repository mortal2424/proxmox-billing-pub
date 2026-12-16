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
        submit.disabled = form.querySelectorAll('[data-zone]:checked:not(:disabled)').length < 2;
    };
    form.addEventListener('change', update);
    update();
});
