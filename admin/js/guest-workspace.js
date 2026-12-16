(() => {
    const byId = id => document.getElementById(id);
    const {nodes, meta, csrf} = JSON.parse(byId('aw-inventory').textContent);
    const search = byId('aw-table-search');
    const headerSearch = byId('aw-search');
    const owner = byId('aw-owner');
    const status = byId('aw-status');
    const node = byId('aw-node');
    const size = byId('aw-page-size');
    const body = byId('aw-guest-rows');
    const detail = byId('aw-detail');
    const filters = document.querySelector('.aw-filters');
    const labels = {
        running: ['Запущена','ok'], stopped: ['Остановлена','neutral'], suspended: ['Приостановлена','warning'],
        creating: ['Создаётся','neutral'], error: ['Ошибка','danger'], unknown: ['Нет данных','neutral']
    };
    const verbs = {start: 'Запустить', stop: 'Остановить', reboot: 'Перезапустить'};
    const gb = value => (Number(value || 0) / 1073741824).toLocaleString('ru-RU', {maximumFractionDigits: 1});
    const key = guest => [guest.nodeId,guest.type,guest.vmid].join(':');
    let inventory = Object.values(meta);
    let selection;
    let detailTrigger;
    let tab = 'general';
    let page = 0;
    let filtered = [];
    let working = false;
    let loading = false;
    let historyRequest;
    const query = new URLSearchParams(location.search);
    const newInterface = document.documentElement.dataset.panelInterface === 'new';

    function element(tag, text, className) {
        const item = document.createElement(tag);
        if (text !== undefined) item.textContent = text;
        if (className) item.className = className;
        return item;
    }

    function badge(guest) {
        const [title,tone] = labels[guest.status] || labels.unknown;
        return element('span', title, 'aw-pill ' + tone);
    }

    function updateOwners() {
        const previous = owner.value;
        const choices = [...new Set(inventory.map(item => item.owner).filter(Boolean))].sort();
        owner.replaceChildren(new Option('Все владельцы',''), ...choices.map(name => new Option(name,name)));
        if (choices.includes(previous)) owner.value = previous;
    }

    function drawList() {
        const term = search.value.trim().toLocaleLowerCase('ru-RU');
        filtered = inventory.filter(item =>
            (!owner.value || item.owner === owner.value) &&
            (!status.value || item.status === status.value) &&
            (!node.value || String(item.nodeId) === node.value) &&
            [item.name,item.vmid,item.ip,item.node,item.owner,item.email,item.image]
                .join(' ').toLocaleLowerCase('ru-RU').includes(term));
        const perPage = Number(size.value);
        const pages = Math.max(1, Math.ceil(filtered.length / perPage));
        page = Math.min(page, pages - 1);
        const offset = page * perPage;
        body.replaceChildren();
        for (const guest of filtered.slice(offset, offset + perPage)) {
            const row = element('tr');
            if (selection && key(selection) === key(guest)) row.dataset.selected = '';
            const name = element('button', undefined, 'aw-row-name');
            name.type = 'button';
            const icon = element('i', undefined, 'fas ' + (guest.type === 'lxc' ? 'fa-box' : 'fa-server') + ' aw-tile');
            icon.setAttribute('aria-hidden','true');
            const title = element('span',guest.name);
            title.append(element('small',guest.image || guest.type.toUpperCase()));
            name.append(icon,title);
            name.setAttribute('aria-expanded', String(row.hasAttribute('data-selected')));
            name.setAttribute('aria-controls','aw-detail');
            if (newInterface) name.dataset.guestKey = key(guest);
            name.addEventListener('click', () => select(guest));
            const more = element('button','···','aw-row-menu');
            more.type = 'button';
            more.setAttribute('aria-label','Действия для ' + guest.name);
            more.addEventListener('click',() => select(guest));
            for (const value of [name,guest.vmid,guest.node,guest.owner || '—',badge(guest),guest.cpus + ' vCPU, ' + gb(guest.ram) + ' ГиБ RAM',more]) {
                const cell = element('td');
                cell.append(value);
                row.append(cell);
            }
            body.append(row);
        }
        byId('aw-guest-empty').hidden = loading || filtered.length > 0;
        byId('aw-filtered').textContent = filtered.length + ' ВМ';
        byId('aw-page-summary').textContent = filtered.length ? 'Показано ' + (offset + 1) + '–' + Math.min(offset + perPage, filtered.length) + ' из ' + filtered.length : '';
        byId('aw-page-number').textContent = (page + 1) + ' / ' + pages;
        byId('aw-prev').disabled = page === 0;
        byId('aw-next').disabled = page + 1 >= pages;
        byId('aw-total').textContent = inventory.length;
        byId('aw-running').textContent = inventory.filter(item => item.status === 'running').length + ' запущено';
    }

    function select(guest) {
        historyRequest?.abort();
        byId('aw-metric-history').hidden = true;
        selection = guest;
        tab = 'general';
        byId('aw-action-status').textContent = '';
        drawDetail();
        drawList();
        if (newInterface) {
            detailTrigger = key(guest);
            byId('aw-close').focus();
        }
    }

    function drawDetail() {
        const guest = selection;
        detail.hidden = !guest;
        if (!guest) return;
        byId('aw-detail-name').textContent = guest.name;
        byId('aw-detail-id').textContent = (guest.type === 'lxc' ? 'CTID ' : 'VMID ') + guest.vmid;
        byId('aw-detail-status').replaceChildren(badge(guest));
        const consoleLink = byId('aw-console');
        consoleLink.href = '/admin/vnc_console_prox.php?' + new URLSearchParams({node_id: guest.nodeId, vm_id: guest.vmid, redirect: 1});
        consoleLink.hidden = !guest.live;
        byId('aw-metrics').hidden = !guest.live;
        const uptime = typeof guest.uptime === 'number' ? Math.floor(guest.uptime / 3600) + ' ч ' + Math.floor(guest.uptime / 60 % 60) + ' мин' : '—';
        const data = {
            general:[['ОС',guest.image || guest.type.toUpperCase()],['Нода',guest.node],['IP-адрес',guest.ip],['Владелец',guest.owner],['Создана',guest.created],['Аптайм',uptime]],
            resources:[['vCPU',guest.cpus],['RAM',gb(guest.ram) + ' ГиБ'],['Диск',gb(guest.disk) + ' ГиБ']],
            network:[['IP-адрес',guest.ip],['Сеть',guest.network]],
            disk:[['Хранилище',guest.storage],['Размер',gb(guest.disk) + ' ГиБ']],
        };
        const fields = byId('aw-detail-fields');
        fields.replaceChildren();
        for (const [label,value] of data[tab]) {
            const pair = element('div');
            pair.append(element('dt',label),element('dd',value || '—'));
            fields.append(pair);
        }
        for (const button of document.querySelectorAll('[data-aw-tab]')) button.setAttribute('aria-pressed', String(button.dataset.awTab === tab));
        const usage = byId('aw-detail-usage');
        usage.replaceChildren();
        if (guest.live && ['general','resources'].includes(tab)) {
            for (const [label,percent] of [['vCPU',guest.cpu * 100],['RAM',guest.ram > 0 ? guest.memoryUsed / guest.ram * 100 : NaN]]) {
                if (!Number.isFinite(percent)) continue;
                const line = element('div',undefined,'aw-usage-row');
                const measured = Math.round(Math.min(100,Math.max(0,percent)));
                const meter = element('progress');
                meter.max = 100;
                meter.value = measured;
                meter.setAttribute('aria-label',label);
                line.append(element('strong',label + ' · ' + measured + '%'),meter);
                usage.append(line);
            }
        }
        const power = byId('aw-power');
        power.replaceChildren();
        if (guest.live && ['running','stopped'].includes(guest.status)) {
            for (const action of guest.status === 'running' ? ['stop','reboot'] : ['start']) {
                const button = element('button',verbs[action]);
                button.type = 'button';
                button.disabled = working;
                button.addEventListener('click', () => powerAction(guest, action));
                power.append(button);
            }
        }
    }

    async function loadInventory() {
        if (loading) return;
        loading = true;
        byId('aw-guest-empty').hidden = true;
        const notice = byId('aw-inventory-status');
        notice.textContent = 'Загружаем данные с нод…';
        const loaded = new Set();
        const errors = [];
        const current = [];
        try {
            const queue = Object.entries(nodes);
            async function readNode() {
                for (let entry; (entry = queue.shift()); ) {
                    const [id,name] = entry;
                    try {
                        const response = await fetch('/admin/get_node_vms.php?' + new URLSearchParams({view:'inventory',node_id:id}), {cache:'no-store'});
                        const data = await response.json();
                        if (!response.ok || !Array.isArray(data.vms)) throw new Error();
                        for (const guest of data.vms) {
                            const cached = meta[id + ':' + guest.type + ':' + guest.vmid];
                            const row = {...cached,...guest,nodeId:Number(id),node:name,live:true};
                            if (cached && cached.status === 'suspended') row.status = 'suspended';
                            current.push(row);
                        }
                        loaded.add(Number(id));
                    } catch {
                        errors.push(name);
                    }
                }
            }
            await Promise.all(Array.from({length:Math.min(queue.length,4)},readNode));
            inventory = [...current,...Object.values(meta).filter(guest => !loaded.has(guest.nodeId))]
                .sort((a,b)=>a.name.localeCompare(b.name,'ru') || a.vmid-b.vmid);
            updateOwners();
            if (selection) selection = inventory.find(guest => key(guest) === key(selection));
            if (!selection && query.has('vmid') && query.has('node')) {
                selection = inventory.find(guest => String(guest.vmid) === query.get('vmid') && String(guest.nodeId) === query.get('node'));
                query.delete('vmid');
            }
            if (!selection && !newInterface && matchMedia('(min-width:1191px)').matches && page === 0 && !detail.hasAttribute('data-closed')) selection = inventory[0];
            notice.textContent = errors.length ? 'Нет свежих данных с нод: ' + errors.join(', ') + '. Для них показаны записи биллинга.' : '';
        } finally {
            loading = false;
            drawDetail();
            drawList();
        }
    }

    async function powerAction(guest,action) {
        if (working || !window.confirm(verbs[action] + ' «' + guest.name + '» на ' + guest.node + '?')) return;
        working = true;
        drawDetail();
        const message = byId('aw-action-status');
        message.textContent = 'Выполняется…';
        try {
            const response = await fetch('/admin/vm_action.php', {
                method:'POST',
                body:new URLSearchParams({action, type:guest.type, node_id:guest.nodeId, vmid:guest.vmid, form_csrf:csrf})
            });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.error || 'Команда не выполнена.');
            message.textContent = 'Команда выполнена.';
            await loadInventory();
        } catch (error) {
            message.textContent = error.message;
        } finally {
            working = false;
            drawDetail();
        }
    }

    byId('aw-metrics').addEventListener('click', async () => {
        if (!selection?.live) return;
        historyRequest?.abort();
        const request = new AbortController();
        historyRequest = request;
        const canvas = byId('aw-history-chart');
        const output = byId('aw-history-status');
        byId('aw-metric-history').hidden = false;
        canvas.hidden = true;
        output.textContent = 'Получаем замеры…';
        try {
            const url = '/admin/get_node_vms.php?' + new URLSearchParams({
                view:'guest-metrics',node_id:selection.nodeId,vmid:selection.vmid,type:selection.type
            });
            const response = await fetch(url,{signal:request.signal,cache:'no-store'});
            const data = await response.json();
            if (request.signal.aborted) return;
            if (!response.ok || !Array.isArray(data.points)) throw new Error();
            if (!data.points.some(point => point.cpu !== null || point.ram !== null)) {
                output.textContent = 'Замеров за этот период нет.';
                return;
            }
            const ctx = canvas.getContext('2d');
            ctx.clearRect(0,0,canvas.width,canvas.height);
            ctx.lineWidth = 2;
            for (const [metric,color] of [['cpu','#009d89'],['ram','#4b8ff1']]) {
                let connected = false;
                ctx.beginPath();
                ctx.strokeStyle = color;
                data.points.forEach((point,index) => {
                    if (!Number.isFinite(point[metric])) { connected = false; return; }
                    const x = 4 + index * (canvas.width - 8) / Math.max(1,data.points.length - 1);
                    const y = canvas.height - 4 - Math.max(0,Math.min(100,point[metric])) * (canvas.height - 8) / 100;
                    if (connected) ctx.lineTo(x,y);
                    else ctx.moveTo(x,y);
                    connected = true;
                });
                ctx.stroke();
            }
            output.textContent = '';
            canvas.hidden = false;
        } catch (error) {
            if (error.name !== 'AbortError') output.textContent = 'Не удалось загрузить метрики.';
        }
    });
    for (const button of document.querySelectorAll('[data-aw-tab]')) button.addEventListener('click', () => { tab = button.dataset.awTab; drawDetail(); });
    if (newInterface) {
        detail.addEventListener('keydown', event => {
            if (event.key === 'Escape') byId('aw-close').click();
        });
    }
    byId('aw-close').addEventListener('click', () => {
        historyRequest?.abort();
        byId('aw-metric-history').hidden = true;
        detail.dataset.closed = '';
        selection = undefined;
        drawDetail();
        drawList();
        const trigger = newInterface && detailTrigger
            ? [...body.querySelectorAll('[data-guest-key]')].find(button => button.dataset.guestKey === detailTrigger)
            : null;
        (trigger || search).focus();
        detailTrigger = null;
    });
    byId('aw-prev').addEventListener('click', () => { page--; drawList(); });
    byId('aw-next').addEventListener('click', () => { page++; drawList(); });
    filters.addEventListener('input', () => { page = 0; headerSearch.value = search.value; drawList(); });
    headerSearch.addEventListener('input', () => { page = 0; search.value = headerSearch.value; drawList(); });
    size.addEventListener('change', () => { page = 0; drawList(); });
    byId('aw-refresh').addEventListener('click', loadInventory);
    byId('aw-export').addEventListener('click', () => {
        const data = filtered.map(({name,vmid,node,type,owner,status,cpus,ram,disk}) => ({name,vmid,node,type,owner,status,cpus,ram,disk}));
        const url = URL.createObjectURL(new Blob([JSON.stringify(data,null,2)],{type:'application/json'}));
        const link = element('a');
        link.href = url;
        link.download = 'homevlad-vms.json';
        link.click();
        setTimeout(() => URL.revokeObjectURL(url),1000);
    });
    updateOwners();
    drawList();
    loadInventory();
})();
