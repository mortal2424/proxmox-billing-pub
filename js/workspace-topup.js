(() => {
    const panel = document.querySelector('.billing-top-up-panel');
    if (panel && 'ResizeObserver' in window) {
        const updatePosition = () => panel.classList.toggle('is-short', panel.offsetHeight + 110 <= window.innerHeight);
        new ResizeObserver(updatePosition).observe(panel);
        window.addEventListener('resize', updatePosition);
        updatePosition();
    }
    const form = document.querySelector('.topup-form');
    if (!form) return;
    const amount = form.querySelector('#amount');
    const format = new Intl.NumberFormat('ru-RU', {style:'currency', currency:'RUB', maximumFractionDigits:0});
    const render = () => {
        const method = form.elements.payment_method.value;
        const invoice = method === 'invoice';
        document.getElementById('topup-total').textContent = amount.validity.valid ? format.format(Number(amount.value)) : 'Укажите сумму';
        document.getElementById('topup-submit').textContent = invoice ? 'Сформировать счёт' : 'Создать заявку';
        form.querySelectorAll('[data-topup-amount]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.topupAmount === amount.value)));
    };
    form.querySelectorAll('[data-topup-amount]').forEach(button => button.addEventListener('click', () => {
        amount.value = button.dataset.topupAmount;
        render();
    }));
    form.addEventListener('input', render);
    form.addEventListener('submit', () => {
        const button = document.getElementById('topup-submit');
        button.disabled = true;
        button.textContent = 'Создаём заявку…';
    });
    render();
})();
