(() => {
    const zones = document.getElementById('dns-zones');
    if (!zones) return;
    const project = zones.dataset.project;
    function selectTab(zone, name) {
        if (!zone.querySelector('[data-tab]')) return;
        for (const tab of zone.querySelectorAll('[data-tab]'))
            tab.setAttribute('aria-pressed', String(tab.dataset.tab === name));
        for (const pane of zone.querySelectorAll('[data-pane]')) pane.hidden = pane.dataset.pane !== name;
    }
    const key = zone => 'hv.dns.' + project + '.' + zone.id;
    function restore(zone) {
        try {
            const name = localStorage.getItem(key(zone));
            if (['records','links','settings','checks'].includes(name)) selectTab(zone, name);
        } catch {}
    }
    zones.querySelectorAll('article').forEach(restore);
    function filter(e) {
        if (!e.target.closest('.dz-tools')) return;
        const pane = e.target.closest('[data-pane]');
        const term = pane.querySelector('input').value.trim().toLowerCase();
        const type = pane.querySelector('.dz-tools select')?.value;
        let count = 0;
        for (const item of pane.querySelectorAll('[data-item]')) {
            item.hidden = Boolean(type && type !== item.dataset.type) || !item.textContent.toLowerCase().includes(term);
            if (!item.hidden) count++;
        }
        pane.querySelector('[data-empty]').hidden = count > 0;
    }
    zones.addEventListener('input',filter);
    zones.addEventListener('change',filter);
    zones.addEventListener('click',async e => {
        const btn=e.target.closest('button');
        if (!btn) return;
        const zone=btn.closest('article');
        const {tab,copy,open}=btn.dataset;
        if (tab) {
            selectTab(zone,tab);
            try {localStorage.setItem(key(zone),tab);} catch {}
        } else if (copy !== undefined) {
            try {
                await navigator.clipboard.writeText(copy);
                btn.querySelector('i').className='fas fa-check';
                setTimeout(()=>btn.querySelector('i').className='far fa-copy',1400);
            } catch { window.prompt('Скопируйте значение',copy); }
        } else if (btn.matches('[data-expand]')) {
            const more=btn.closest('[data-item]').querySelector('.dz-more');
            more.hidden=!more.hidden;
            btn.setAttribute('aria-expanded',String(!more.hidden));
        } else if (btn.matches('.dz-close')) {
            btn.closest('dialog').close();
        } else if (open) {
            const dialog=zone.querySelector('dialog[data-dialog="'+open+'"]');
            if (open==='record') {
                const form=dialog.querySelector('form');
                form.reset();
                const rec=btn.dataset.rec ? JSON.parse(btn.dataset.rec) : null;
                const fields=form.elements;
                fields.record.value=btn.dataset.id || '';
                fields.host.readOnly=Boolean(rec);
                fields.type.disabled=Boolean(rec);
                dialog.querySelector('h2').textContent=rec?'Изменить запись':'Добавить запись';
                fields.action.value=rec?'edit_record':'add_record';
                fields.action.textContent=rec?'Сохранить':'Добавить';
                if (rec) {
                    fields.host.value=rec.name;
                    fields.type.value=rec.type;
                    fields.ttl.value=rec.ttl;
                    fields.value.value=rec.type==='TXT'?rec.value.slice(1,-1).replace(/\\(["\\])/g,'$1'):rec.value;
                }
                fields.action.disabled=!fields.type.value;
                form.querySelector('.dns-types-note').hidden=Boolean(fields.type.value);
                hint(fields.type);
                syncTypes();
            }
            dialog.showModal();
        }
    });
    zones.addEventListener('submit',e=>{
        if(e.target.dataset.confirm && !window.confirm(e.target.dataset.confirm)) e.preventDefault();
    });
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
        const address = form.closest('.dns-address');
        const report = (address || form.closest('article')).querySelector('.dns-report');
        button.disabled = true;
        report.hidden = false;
        report.textContent = address ? 'Проверяем PTR…' : 'Проверяем делегирование и ответы DNS…';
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
                select.form.elements.action.disabled = !types?.length || (select.disabled && !select.value);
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
                        next.querySelector('[data-pane=checks] > .dns-report').replaceWith(card.querySelector('[data-pane=checks] > .dns-report'));
                        restore(next);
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
