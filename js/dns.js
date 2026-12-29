(() => {
    const zones = document.getElementById('dns-zones');
    if (!zones) return;
    const project = zones.dataset.project;
    function openLinkedZone() {
        if (!/^#dns-zone-\d+$/.test(location.hash)) return;
        const zone = document.getElementById(location.hash.slice(1));
        if (!zone || !zones.contains(zone)) return;
        zone.querySelector('.sr-row').open = true;
    }
    openLinkedZone();
    window.addEventListener('hashchange', openLinkedZone);
    zones.addEventListener('submit', async event => {
        const form = event.target;
        if (!form.matches('.dns-check')) return;
        event.preventDefault();
        const button = form.querySelector('button');
        const report = form.closest('article').querySelector('.dns-report');
        button.disabled = true;
        report.hidden = false;
        report.textContent = 'Проверяем делегирование и ответы DNS…';
        try {
            const response = await fetch('/templates/dns.php', {
                method: 'POST', body: new FormData(form), signal: AbortSignal.timeout(20000)
            });
            if (response.status === 429) {
                report.textContent = 'Повторите проверку через 5 секунд.';
                return;
            }
            if (!response.ok || response.redirected) throw new Error();
            const data = await response.json();
            report.replaceChildren();
            for (const [name, [status, message]] of Object.entries(data)) {
                const item = document.createElement('div');
                item.dataset.status = status;
                const label = document.createElement('b');
                const result = document.createElement('span');
                label.textContent = name;
                result.textContent = message;
                item.append(label, result);
                report.append(item);
            }
            const time = document.createElement('small');
            time.textContent = 'Проверено в ' + new Date().toLocaleTimeString('ru-RU');
            report.append(time);
        } catch {
            report.textContent = 'Не удалось получить результат. Повторите проверку или обновите страницу.';
        } finally {
            button.disabled = false;
        }
    });
    const examples = {
        A:'192.0.2.1', AAAA:'2001:db8::1', CAA:'0 issue "letsencrypt.org"',
        CNAME:'host.example.org.', MX:'10 mail.example.org.', NS:'ns1.example.org.',
        PTR:'server.example.org.', SRV:'10 5 443 service.example.org.',
        SPF:'"v=spf1 -all"', TXT:'Текст без кавычек', LOC:'52 22 23 N 4 53 32 E 2m'
    };
    function hint(select) {
        select.form.elements.value.placeholder = examples[select.value] || 'Значение в формате DNS';
    }
    zones.addEventListener('change', e => {
        if (e.target.matches('.dns-add select[name=type]')) {
            hint(e.target);
            e.target.form.querySelector('.dns-types-note').hidden = true;
        }
    });
    let checkingTypes = false;
    async function syncTypes() {
        if (checkingTypes || document.hidden) return;
        checkingTypes = true;
        try {
            const response = await fetch('/templates/dns.php?types=' + encodeURIComponent(project),
                {cache:'no-store', signal:AbortSignal.timeout(8000)});
            if (!response.ok || response.redirected) return;
            const types = await response.json();
            for (const select of zones.querySelectorAll('.dns-add select[name=type]')) {
                const current = select.value;
                const note = select.form.querySelector('.dns-types-note');
                if (JSON.stringify(Array.from(select.options, o => o.value)) !== JSON.stringify(types || [])) {
                    select.replaceChildren(...(types || []).map(t => new Option(t,t)));
                    if (current) select.value = current;
                }
                select.required = true;
                select.form.querySelector('button').disabled = !types?.length;
                note.hidden = Boolean(types?.length && select.value);
                note.textContent = types === null ? 'Список типов временно недоступен' :
                    types.length ? 'Выберите доступный тип записи' : 'Создание записей выключено в PowerDNS-Admin';
                hint(select);
            }
        } catch { /* The server rechecks the policy on submit. */ }
        finally { checkingTypes = false; }
    }
    zones.addEventListener('toggle', e => {
        if (e.target.open && e.target.querySelector('.dns-add')) syncTypes();
    }, true);
    setInterval(() => {
        if (zones.querySelector('details[open] .dns-add')) syncTypes();
    }, 30000);
    const schedule = () => {
        if (zones.querySelector('[data-waiting]')) setTimeout(refresh, 5000);
    };
    async function refresh() {
        if (document.hidden) return schedule();
        try {
            const response = await fetch('/templates/dns.php?updates=' + encodeURIComponent(project), {
                cache: 'no-store', signal: AbortSignal.timeout(12000)
            });
            if (response.redirected || response.status === 409) return;
            if (response.ok && response.headers.get('X-DNS-Project') === project) {
                const fragment = document.createElement('template');
                fragment.innerHTML = await response.text();
                for (const card of zones.querySelectorAll('[data-waiting]')) {
                    const next = fragment.content.getElementById(card.id);
                    if (!next) card.remove();
                    else if (!next.hasAttribute('data-waiting')) {
                        next.querySelector('.dns-report').replaceWith(card.querySelector('.dns-report'));
                        next.querySelector('.sr-row').open = card.querySelector('.sr-row').open;
                        card.replaceWith(next);
                    }
                }
            }
        } catch {
            // Retry transient failures without touching other forms.
        }
        schedule();
    }
    schedule();
})();
