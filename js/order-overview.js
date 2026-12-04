(() => {
    const form = document.getElementById('vm-order-form');
    const overview = form.querySelector('.order-overview');
    const byId = id => document.getElementById(id);
    const selectedText = select => select?.value ? select.selectedOptions[0]?.textContent.trim() : '';
    const rubles = new Intl.NumberFormat('ru-RU', { style: 'currency', currency: 'RUB', maximumFractionDigits: 6 });
    const set = (key, text) => { overview.querySelector(`[data-order-value="${key}"]`).textContent = text || '—'; };

    function update() {
        const custom = byId('is-custom').value === '1';
        const tariff = form.querySelector('#regular-tariffs input[name="tariff_id"]:checked');
        const resources = custom
            ? [byId('custom_cpu').value, byId('custom_ram').value, byId('custom_disk').value]
            : tariff ? [tariff.dataset.cpu, tariff.dataset.ram, tariff.dataset.disk] : [];
        const installMethod = byId('install-method')?.value;
        const image = byId('vm-type').value === 'lxc'
            ? byId('template-select')
            : installMethod === 'cloud' ? byId('cloud-image-select') : byId('iso-select');

        set('zone', selectedText(byId('node-select')));
        set('network', selectedText(byId('network-select')));
        set('image', selectedText(image));
        set('resources', resources.length ? `${resources[0]} vCPU · ${resources[1]} МиБ · ${resources[2]} ГиБ` : '');

        const rawHourly = byId('custom-total-price')?.textContent.trim();
        const hourly = custom && rawHourly ? Number(rawHourly.replaceAll(',', '')) : NaN;
        const regularPrice = tariff?.labels[0]?.querySelector('.tariff-price')?.textContent.trim();
        overview.querySelector('[data-order-hour]').hidden = !custom;
        overview.querySelector('[data-order-day]').hidden = !custom;
        overview.querySelector('[data-order-month-label]').textContent = custom ? '30 дней' : 'Месяц';
        set('hour', Number.isFinite(hourly) ? rubles.format(hourly) : '');
        set('day', Number.isFinite(hourly) ? rubles.format(hourly * 24) : '');
        set('month', Number.isFinite(hourly) ? rubles.format(hourly * 720) : regularPrice);
    }

    let frame = 0;
    const schedule = () => {
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(update);
    };
    for (const event of ['input', 'change', 'click']) form.addEventListener(event, schedule);
    const observer = new MutationObserver(schedule);
    form.querySelectorAll('select, #custom-total-price').forEach(element => {
        observer.observe(element, { childList: true, subtree: true, characterData: true });
    });
    update();
})();
