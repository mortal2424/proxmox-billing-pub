(() => {
    'use strict';
    document.body.classList.add('focus-view');
    const button = (text, action) => {
        const el = document.createElement('button');
        el.type = 'button';
        el.textContent = text;
        el.addEventListener('click', action);
        return el;
    };

    const toggle = document.querySelector('#portal-sidebar-toggle');
    if (toggle && document.querySelector('#portal-sidebar')) {
        const nav = document.createElement('nav');
        nav.className = 'focus-mobile';
        nav.setAttribute('aria-label', 'Быстрый доступ');
        for (const [page, label, icon] of [['dashboard','Обзор','house'],['my_vms','Ресурсы','server'],['my_networks','Сети','network-wired'],['billing','Баланс','wallet']]) {
            const link = document.createElement('a');
            link.href = '/templates/' + page + '.php';
            link.innerHTML = '<i aria-hidden="true" class="fas fa-' + icon + '"></i>' + label;
            if (link.pathname === location.pathname) link.setAttribute('aria-current','page');
            nav.append(link);
        }
        const more = button('Ещё', () => toggle.click());
        more.insertAdjacentHTML('afterbegin','<i aria-hidden="true" class="fas fa-bars"></i>');
        nav.append(more);
        document.body.append(nav);
    }

    const total = document.querySelector('.focus-total');
    const amount = document.querySelector('#payment-form #amount');
    if (total && amount) {
        const rub = new Intl.NumberFormat('ru-RU', {style:'currency', currency:'RUB'});
        const update = () => total.querySelector('output').value = amount.validity.valid && amount.value
            ? rub.format(Number(total.dataset.balance) + amount.valueAsNumber) : '—';
        amount.addEventListener('input', update);
        amount.form.addEventListener('click', () => queueMicrotask(update));
        window.addEventListener('pageshow', update);
        update();
    }

    const rows = [...document.querySelectorAll('tr[data-vpn-state]')];
    if (rows.length) {
        const tabs = document.createElement('div');
        tabs.className = 'focus-tabs';
        const pending = rows.filter(row => row.dataset.vpnState === 'provisioned');
        for (const [label, set] of [['Все',rows],['Ждут подтверждения',pending],['Активные',rows.filter(r => r.dataset.vpnState === 'active')]]) {
            const tab = button(label + ' · ' + set.length, () => {
                rows.forEach(row => row.hidden = !set.includes(row));
                for (const child of tabs.children) child.setAttribute('aria-pressed', String(child === tab));
            });
            tab.disabled = !set.length;
            tab.setAttribute('aria-pressed', String(set === rows));
            tabs.append(tab);
        }
        rows[0].closest('.aw-table-scroll').before(tabs);
    }

    const form = document.querySelector('#vm-order-form.order-workspace');
    if (!form) return;
    const fields = form.querySelector('.order-fields');
    const sections = [...fields.querySelectorAll(':scope > .form-section')];
    const submit = form.querySelector('#submit-btn');
    if (sections.length !== 3 || !submit) return;
    const steps = document.createElement('nav');
    steps.className = 'focus-tabs';
    steps.setAttribute('aria-label','Этапы заказа');
    const review = document.createElement('section');
    review.className = 'form-section';
    fields.append(review);
    sections.push(review);
    const controls = document.createElement('div');
    controls.className = 'focus-controls';
    let current = 0;
    function show(index) {
        current = index;
        sections.forEach((section,i) => {
            section.classList.toggle('focus-off', i !== index);
            steps.children[i].setAttribute('aria-pressed', String(i === index));
            steps.children[i].disabled = i > index + 1;
        });
        form.querySelector('.order-type-bar').classList.toggle('focus-off',index !== 0);
        submit.classList.toggle('focus-off',index !== 3);
        back.hidden = index === 0;
        next.hidden = index === 3;
        if (index === 3) {
            review.innerHTML = '<h3>Проверьте заказ</h3><p>Сверьте параметры и стоимость перед созданием ресурса.</p>';
            for (const [name, selector] of [['Тип','.vm-type-btn.active'],['Хранилище','#storage-select'],['Сеть','#network-select'],['Имя хоста','#order-hostname']]) {
                const el = form.querySelector(selector);
                const value = el?.selectedOptions?.[0]?.textContent || el?.value || el?.textContent;
                if (!value) continue;
                const p = document.createElement('p');
                p.textContent = name + ' — ' + value.trim();
                review.append(p);
            }
        }
    }
    function go(index) {
        if (index > current) {
            if (current === 1 && form.querySelector('#is-custom')?.value === '0'
                && !form.querySelector('#regular-tariffs input[name="tariff_id"]:checked')) {
                let warning = sections[current].querySelector('.focus-tariff-warning');
                if (!warning) {
                    warning = document.createElement('p');
                    warning.className = 'focus-tariff-warning';
                    warning.setAttribute('role','alert');
                    warning.textContent = 'Выберите готовый тариф или настройте свои ресурсы.';
                    sections[current].prepend(warning);
                    sections[current].addEventListener('change', () => warning.remove(), {once:true});
                }
                warning.scrollIntoView({block:'center'});
                return;
            }
            const invalid = [...sections[current].querySelectorAll('input,select,textarea')]
                .find(el => el.willValidate && !el.validity.valid);
            if (invalid) { invalid.reportValidity(); return; }
        }
        show(index);
        steps.children[index].focus({preventScroll:true});
        steps.scrollIntoView({block:'start'});
    }
    const back = button('← Назад', () => go(current - 1));
    const next = button('Далее →', () => go(current + 1));
    controls.append(back,next);
    ['Тип и зона','Конфигурация','Сеть и доступ','Проверка'].forEach((label,i) =>
        steps.append(button((i+1) + '. ' + label, () => go(i))));
    form.prepend(steps);
    fields.append(controls);
    form.addEventListener('invalid', event => {
        const index = sections.findIndex(s => s.contains(event.target));
        if (index >= 0 && index < current) show(index);
    }, true);
    form.addEventListener('submit', event => {
        if (current === 3) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        go(current + 1);
    }, true);
    show(0);
})();
