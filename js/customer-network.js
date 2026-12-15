(() => {
    const source = document.getElementById('customer-network-data');
    if (!source) return;
    const data = JSON.parse(source.textContent);
    const list = document.querySelector('[data-network-list]');
    const graph = document.querySelector('[data-network-graph]');
    const progress = document.querySelector('[data-network-progress]');
    const search = document.querySelector('[data-network-search]');
    const kind = document.querySelector('[data-network-kind]');
    const labels = {external: 'Внешняя', private: 'Изолированная', vpn: 'L3VPN'};
    const states = {pending: 'Ожидает настройки', deleting: 'Ожидает очистки', attention: 'Требует проверки'};
    const results = new Map();
    let unavailable = 0;

    function element(tag, className = '', text = '') {
        const node = document.createElement(tag);
        node.className = className;
        node.textContent = text;
        return node;
    }

    function locationLabel(segment) {
        return [segment.zone, segment.node].filter(Boolean).join(' · ');
    }

    function resourceLink(port) {
        const resource = data.resources[port.guest];
        const link = element('a', 'customer-network-resource', resource.name);
        link.href = '/templates/vm_settings.php?id=' + encodeURIComponent(port.guest);
        return link;
    }

    function portText(port) {
        return [port.slot, port.mac, port.ip].filter(Boolean).join(' · ');
    }

    function livePrivatePort(segment, port) {
        const result = results.get(port.guest);
        const actual = result?.privatePorts.find(item => item.network === segment.id && item.slot === port.slot && item.mac === port.mac);
        if (actual) return {...port, ip: actual.ip, state: 'ready'};
        return {...port, state: result ? 'attention' : 'saved'};
    }

    function externalPorts() {
        const saved = data.external.filter(port => !results.has(port.guest));
        for (const [guest, info] of results) {
            saved.push(...info.ports.map(port => ({...port, guest, state: 'ready'})));
        }
        return saved;
    }

    function groupsBy(ports, key) {
        const groups = new Map();
        for (const port of ports) {
            const id = port[key];
            if (!groups.has(id)) groups.set(id, []);
            groups.get(id).push(port);
        }
        return groups;
    }

    function renderList(ports) {
        const open = new Set([...list.querySelectorAll('details[open]')].map(group => group.dataset.networkGroup));
        const focused = document.activeElement?.closest('[data-network-group]')?.dataset.networkGroup;
        const fragment = document.createDocumentFragment();
        for (const [key, connections] of groupsBy(ports, 'group')) {
            const first = connections[0];
            const group = element('details', 'customer-network-group');
            group.dataset.networkGroup = key;
            group.open = open.has(key);
            const heading = element('summary', 'customer-network-group-title');
            heading.append(element('strong', '', first.label), element('small', '', [first.zone, 'портов: ' + connections.length].filter(Boolean).join(' · ')));

            const wrapper = element('div', 'customer-network-table-scroll');
            const table = element('table', 'customer-network-table');
            const head = table.createTHead().insertRow();
            for (const title of ['Ресурс', 'Порт', 'Нода', 'IP-адреса', 'MAC']) {
                const column = element('th', '', title);
                column.scope = 'col';
                head.append(column);
            }
            const body = table.createTBody();
            for (const port of connections) {
                const row = body.insertRow();
                row.insertCell().append(resourceLink(port));
                row.insertCell().textContent = port.slot + (port.vlan ? ' · VLAN ' + port.vlan : '');
                row.insertCell().textContent = port.node || '—';
                row.insertCell().textContent = port.ip || (port.state === 'ready' ? 'Адрес не подтверждён' : '—');
                row.insertCell().textContent = port.mac || '—';
            }
            wrapper.append(table);
            group.append(heading, wrapper);
            fragment.append(group);
        }
        if (!ports.length) fragment.append(element('p', 'pn-muted', 'Внешние подключения не найдены.'));
        list.replaceChildren(fragment);
        if (focused) [...list.querySelectorAll('details')].find(group => group.dataset.networkGroup === focused)?.querySelector('summary')?.focus();
    }

    function renderGraph(ports) {
        const query = search.value.trim().toLocaleLowerCase('ru');
        const networks = [...data.private];
        for (const [id, connections] of groupsBy(ports, 'segment')) {
            const first = connections[0];
            networks.push({
                id, name: first.label, vlan: first.vlan, kind: 'external',
                segments: [{node: first.node, zone: first.zone, state: 'ready', ports: connections}],
            });
        }
        const fragment = document.createDocumentFragment();
        for (const network of networks) {
            if (kind.value && network.kind !== kind.value) continue;
            const match = (...values) => values.filter(Boolean).join(' ').toLocaleLowerCase('ru').includes(query);
            const networkMatches = match(network.name, network.subnet, network.vlan);
            const section = element('section', 'customer-topology-network network-' + network.kind);
            const card = element('header', 'customer-topology-card');
            card.append(element('h2', '', network.name), element('small', '', [
                labels[network.kind], network.subnet, network.vlan ? 'VLAN ' + network.vlan : '', states[network.state],
            ].filter(Boolean).join(' · ')));
            if (network.nat) card.append(element('small', 'customer-network-nat', 'Выход в Интернет через NAT'));
            const segments = element('div', 'customer-topology-segments');
            for (const segment of network.segments) {
                const links = segment.ports
                    .map(port => network.kind === 'external' ? port : livePrivatePort(segment, port))
                    .filter(port => networkMatches || match(locationLabel(segment), data.resources[port.guest].name, portText(port)));
                if (!networkMatches && !links.length && !match(locationLabel(segment))) continue;
                const branch = element('div', 'customer-topology-segment');
                const caption = locationLabel(segment);
                if (caption) branch.append(element('h3', '', caption));
                const endpoints = element('ul', 'customer-topology-ports');
                for (const port of links) {
                    const row = element('li', port.state === 'ready' ? '' : 'network-unconfirmed');
                    const endpoint = element('div', 'customer-topology-endpoint');
                    endpoint.append(resourceLink(port), element('small', '', portText(port)));
                    if (port.state !== 'ready') endpoint.append(element('small', 'pn-muted', 'Подключение не подтверждено'));
                    row.append(endpoint);
                    endpoints.append(row);
                }
                if (links.length) branch.append(endpoints);
                else branch.append(element('p', 'pn-muted', states[segment.state] || (segment.ports.length ? 'Нет совпадений' : 'Нет портов на этой странице')));
                segments.append(branch);
            }
            if (!segments.childElementCount) continue;
            section.append(card, segments);
            fragment.append(section);
        }
        const connected = new Set(ports.map(port => port.guest));
        for (const network of data.private) {
            for (const segment of network.segments) for (const port of segment.ports) connected.add(port.guest);
        }
        if (!kind.value) {
            const disconnected = element('section', 'customer-topology-detached');
            for (const [id, resource] of Object.entries(data.resources)) {
                if (!connected.has(Number(id)) && resource.name.toLocaleLowerCase('ru').includes(query)) {
                    disconnected.append(resourceLink({guest: id}));
                }
            }
            if (disconnected.childElementCount) {
                disconnected.prepend(element('h2', '', 'Ресурсы без сетей на схеме'));
                fragment.append(disconnected);
            }
        }
        if (!fragment.childElementCount) fragment.append(element('p', 'pn-muted', 'Сети и ресурсы по выбранным условиям не найдены.'));
        graph.replaceChildren(fragment);
    }

    function render() {
        const ports = externalPorts();
        if (list) renderList(ports);
        if (graph) renderGraph(ports);
    }

    const guests = Object.keys(data.resources).map(Number);
    async function readPorts() {
        while (guests.length) {
            const guest = guests.shift();
            try {
                const response = await fetch('/api/get_external_network.php?id=' + encodeURIComponent(guest));
                if (!response.ok) throw new Error('Network details unavailable');
                const info = await response.json();
                if (!Array.isArray(info.ports) || !Array.isArray(info.privatePorts)) throw new Error('Invalid network response');
                results.set(guest, info);
            } catch {
                unavailable++;
            }
        }
    }

    search?.addEventListener('input', render);
    kind?.addEventListener('change', render);
    render();
    Promise.all(Array.from({length: Math.min(3, guests.length)}, readPorts)).then(() => {
        render();
        progress.hidden = unavailable === 0;
        if (unavailable) progress.textContent = 'Не удалось проверить адаптеры ресурсов: ' + unavailable + '. Показаны сохранённые подключения.';
    });
})();
