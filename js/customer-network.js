(() => {
    const source = document.getElementById('customer-network-data');
    if (!source) return;
    const data = JSON.parse(source.textContent);
    const list = document.querySelector('[data-network-list]');
    const graph = document.querySelector('[data-network-graph]');
    const map = document.getElementById('network-map');
    const canvas = map?.querySelector('[data-map-canvas]');
    const details = map?.querySelector('[data-map-details]');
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

    function topology(ports) {
        const query = search.value.trim().toLocaleLowerCase('ru');
        const match = (...values) => values.filter(Boolean).join(' ').toLocaleLowerCase('ru').includes(query);
        const networks = [...data.private];
        for (const [id, connections] of groupsBy(ports, 'segment')) {
            const first = connections[0];
            networks.push({
                id, name: first.label, vlan: first.vlan, kind: 'external',
                segments: [{node: first.node, zone: first.zone, state: 'ready', ports: connections}],
            });
        }
        const visible = [];
        for (const network of networks) {
            if (kind.value && network.kind !== kind.value) continue;
            const networkMatches = match(network.name, network.subnet, network.vlan);
            const segments = [];
            for (const segment of network.segments) {
                const links = segment.ports
                    .map(port => network.kind === 'external' ? port : livePrivatePort(segment, port))
                    .filter(port => networkMatches || match(locationLabel(segment), data.resources[port.guest].name, portText(port)));
                if (!networkMatches && !links.length && !match(locationLabel(segment))) continue;
                segments.push({...segment, links});
            }
            if (segments.length) visible.push({...network, segments});
        }
        const connected = new Set(ports.map(port => port.guest));
        for (const network of data.private) {
            for (const segment of network.segments) for (const port of segment.ports) connected.add(port.guest);
        }
        const detached = kind.value ? [] : Object.entries(data.resources)
            .filter(([id, resource]) => !connected.has(Number(id)) && match(resource.name))
            .map(([id]) => id);
        return {networks: visible, detached};
    }

    function networkMetadata(network) {
        return [labels[network.kind], network.subnet, network.vlan ? 'VLAN ' + network.vlan : '', states[network.state]]
            .filter(Boolean).join(' · ');
    }

    function renderTree({networks, detached}) {
        const fragment = document.createDocumentFragment();
        for (const network of networks) {
            const section = element('section', 'customer-topology-network network-' + network.kind);
            const card = element('header', 'customer-topology-card');
            card.append(element('h2', '', network.name), element('small', '', networkMetadata(network)));
            if (network.nat) card.append(element('small', 'customer-network-nat', 'Выход в Интернет через NAT'));
            const segments = element('div', 'customer-topology-segments');
            for (const segment of network.segments) {
                const branch = element('div', 'customer-topology-segment');
                const caption = locationLabel(segment);
                if (caption) branch.append(element('h3', '', caption));
                const endpoints = element('ul', 'customer-topology-ports');
                for (const port of segment.links) {
                    const row = element('li', port.state === 'ready' ? '' : 'network-unconfirmed');
                    const endpoint = element('div', 'customer-topology-endpoint');
                    endpoint.append(resourceLink(port), element('small', '', portText(port)));
                    if (port.state !== 'ready') endpoint.append(element('small', 'pn-muted', 'Подключение не подтверждено'));
                    row.append(endpoint);
                    endpoints.append(row);
                }
                if (segment.links.length) branch.append(endpoints);
                else branch.append(element('p', 'pn-muted', states[segment.state] || (segment.ports.length ? 'Нет совпадений' : 'Нет портов на этой странице')));
                segments.append(branch);
            }
            section.append(card, segments);
            fragment.append(section);
        }
        if (detached.length) {
            const disconnected = element('section', 'customer-topology-detached');
            disconnected.append(element('h2', '', 'Ресурсы без сетей на схеме'));
            detached.forEach(guest => disconnected.append(resourceLink({guest})));
            fragment.append(disconnected);
        }
        if (!fragment.childElementCount) fragment.append(element('p', 'pn-muted', 'Сети и ресурсы по выбранным условиям не найдены.'));
        graph.replaceChildren(fragment);
    }

    function render() {
        const ports = externalPorts();
        if (list) renderList(ports);
        if (graph) {
            const model = topology(ports);
            if (map.hidden) renderTree(model);
            else renderMap(model);
        }
    }

    const mapIcons = {
        internet: 'M3 12a9 9 0 1 0 18 0 9 9 0 1 0-18 0m0 0h18M12 3c-5 5-5 13 0 18 5-5 5-13 0-18',
        external: 'M5 8h14a2 2 0 0 1 2 2v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4a2 2 0 0 1 2-2m2 4h1m3 0h1m3 0h1',
        private: 'M8 10V7a4 4 0 0 1 8 0v3m-9 0h10a2 2 0 0 1 2 2v6a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-6a2 2 0 0 1 2-2m5 4v2',
        vpn: 'M3 7h17m-4-4 4 4-4 4m5 6H4m4-4-4 4 4 4',
        nat: 'M12 3v18M3 12h18M9 6l3-3 3 3m-6 12 3 3 3-3m-9-9-3 3 3 3m12-6 3 3-3 3',
        qemu: 'M4 4h16v12H4zM8 20h8m-4-4v4',
        lxc: 'M3 7l9-4 9 4v10l-9 4-9-4zM3 7l9 4 9-4m-9 4v10',
    };
    const viewport = canvas?.parentElement;
    const mapNodes = new Map();
    let selection = null;
    let mapHeight = 440;
    let bounds = null;
    let drag = null;

    function svg(tag, attributes, contents = '') {
        const node = document.createElementNS('http://www.w3.org/2000/svg', tag);
        for (const [name, value] of Object.entries(attributes)) node.setAttribute(name, value);
        node.textContent = contents;
        return node;
    }

    function updateBounds(next = [0, 0, 940, mapHeight]) {
        bounds = next;
        canvas.setAttribute('viewBox', bounds.join(' '));
    }

    function zoomMap(scale) {
        const [x, y, width, height] = bounds;
        const ratio = Math.min(940 * 2 / width, Math.max(280 / width, scale));
        updateBounds([x + width * (1 - ratio) / 2, y + height * (1 - ratio) / 2, width * ratio, height * ratio]);
    }

    function selectMapNode(id) {
        selection = mapNodes.has(id) ? id : null;
        for (const [key, node] of mapNodes) node.shape.setAttribute('aria-pressed', String(key === selection));
        details.hidden = selection === null;
        details.replaceChildren();
        if (selection === null) return;
        const node = mapNodes.get(selection);
        details.append(element('h2', '', node.name), element('p', 'pn-muted', node.metadata));
        if (node.guest) details.append(resourceLink({guest: node.guest}));
        if (!node.links.length) return;
        const connections = element('ul', 'customer-map-connections');
        for (const {network, segment, port} of node.links) {
            const row = element('li');
            row.append(node.guest ? element('strong', '', network.name) : resourceLink(port));
            const status = port.state !== 'ready' ? 'Подключение не подтверждено' : '';
            row.append(element('small', 'pn-muted', [locationLabel(segment), portText(port), status].filter(Boolean).join(' · ')));
            connections.append(row);
        }
        details.append(connections);
    }

    function renderMap({networks, detached}) {
        const previousHeight = mapHeight;
        const focused = document.activeElement?.getAttribute('data-map-id');
        const byGuest = new Map(detached.map(id => [Number(id), []]));
        const rows = networks.map(network => ({
            network, links: network.segments.flatMap(segment => segment.links.map(port => ({network, segment, port}))),
        }));
        for (const {links} of rows) for (const link of links) {
            const id = Number(link.port.guest);
            if (!byGuest.has(id)) byGuest.set(id, []);
            byGuest.get(id).push(link);
        }
        mapHeight = Math.max(440, Math.max(rows.length, byGuest.size) * 100 + 50);
        if (!bounds || previousHeight !== mapHeight) updateBounds();
        mapNodes.clear();
        const spaced = (index, count) => mapHeight / 2 + (index - (count - 1) / 2) * 100;
        const natCount = networks.filter(network => network.nat).length;
        if (natCount) {
            mapNodes.set('internet', {
                x: 105, y: mapHeight / 2, icon: 'internet', name: 'Интернет', hint: 'Выход через NAT',
                metadata: 'Выход через NAT · сетей: ' + natCount, links: [],
            });
        }
        rows.forEach(({network, links}, index) => {
            const locations = [...new Set(network.segments.map(locationLabel).filter(Boolean))];
            mapNodes.set('network:' + network.id, {
                x: natCount ? 360 : 250, y: spaced(index, rows.length), kind: network.kind,
                icon: network.nat ? 'nat' : network.kind, name: network.name,
                hint: network.nat ? 'Маршрутизатор NAT' : [labels[network.kind], network.kind === 'external' && network.segments[0].node].filter(Boolean).join(' · '),
                metadata: [network.nat ? 'Маршрутизатор NAT' : '', networkMetadata(network), locations.join(', ')].filter(Boolean).join(' · '),
                links,
            });
        });
        [...byGuest].forEach(([guest, links], index) => {
            const resource = data.resources[guest];
            const type = resource.type === 'lxc' ? 'LXC' : 'ВМ';
            mapNodes.set('guest:' + guest, {
                x: 705, y: spaced(index, byGuest.size), guest, icon: resource.type === 'lxc' ? 'lxc' : 'qemu',
                name: resource.name, hint: type, metadata: [type, resource.zone, resource.node].filter(Boolean).join(' · '), links,
            });
        });

        const layer = svg('g', {});
        const wires = svg('g', {'aria-hidden': 'true'});
        function wire(left, right, kind, confirmed) {
            const middle = (left.x + right.x) / 2;
            wires.append(svg('path', {
                d: `M${left.x},${left.y} C${middle},${left.y} ${middle},${right.y} ${right.x},${right.y}`,
                class: 'customer-map-wire network-' + kind + (confirmed ? '' : ' network-unconfirmed'),
            }));
        }
        for (const {network, links} of rows) {
            const origin = mapNodes.get('network:' + network.id);
            if (network.nat) wire(mapNodes.get('internet'), origin, network.kind, true);
            for (const [guest, connections] of groupsBy(links.map(link => link.port), 'guest')) {
                wire(origin, mapNodes.get('guest:' + guest), network.kind, connections.every(port => port.state === 'ready'));
            }
        }
        for (const [id, node] of mapNodes) {
            const shape = svg('g', {
                class: 'customer-map-node network-' + (node.kind || node.icon),
                transform: `translate(${node.x} ${node.y})`, role: 'button', tabindex: 0,
                'aria-label': node.name + ' · ' + node.hint, 'data-map-id': id,
            });
            const name = [...node.name];
            shape.append(svg('title', {}, node.name + ' · ' + node.hint), svg('circle', {r: 24}));
            shape.append(svg('path', {d: mapIcons[node.icon], transform: 'translate(-12 -12)', class: 'customer-map-icon'}));
            shape.append(svg('text', {x: 0, y: 44, class: 'customer-map-label'}, name.length > 25 ? name.slice(0, 24).join('') + '…' : node.name));
            shape.append(svg('text', {x: 0, y: 60, class: 'customer-map-label customer-map-hint'}, node.hint));
            node.shape = shape;
            layer.append(shape);
        }
        if (!mapNodes.size) layer.append(svg('text', {x: 470, y: 220, class: 'customer-map-label'}, 'Сети и ресурсы по выбранным условиям не найдены.'));
        canvas.replaceChildren(wires, layer);
        selectMapNode(selection);
        if (focused) (mapNodes.get(focused)?.shape ?? viewport).focus();
    }

    if (map) {
        const viewButtons = document.querySelectorAll('[data-network-view]');
        for (const button of viewButtons) button.addEventListener('click', () => {
            const showMap = button.dataset.networkView === 'map';
            map.hidden = !showMap;
            graph.hidden = showMap;
            for (const choice of viewButtons) choice.setAttribute('aria-pressed', String(choice === button));
            render();
        });
        for (const button of map.querySelectorAll('[data-map-zoom]')) button.addEventListener('click', () => {
            if (button.dataset.mapZoom === 'fit') updateBounds();
            else zoomMap(button.dataset.mapZoom === 'in' ? 0.8 : 1.25);
        });
        map.querySelector('[data-map-labels]').addEventListener('click', event => {
            const hidden = canvas.classList.toggle('customer-map-hide-labels');
            event.currentTarget.setAttribute('aria-pressed', String(!hidden));
        });
        canvas.addEventListener('click', event => {
            const target = event.target.closest('[data-map-id]');
            if (target) selectMapNode(target.getAttribute('data-map-id'));
        });
        viewport.addEventListener('keydown', event => {
            const target = event.target.closest('[data-map-id]');
            if (target && ['Enter', ' '].includes(event.key)) {
                event.preventDefault();
                selectMapNode(target.getAttribute('data-map-id'));
            }
            const offset = {ArrowUp: [0, -42], ArrowDown: [0, 42], ArrowLeft: [-42, 0], ArrowRight: [42, 0]}[event.key];
            if (event.target === viewport && offset) {
                event.preventDefault();
                const [x, y, width, height] = bounds;
                updateBounds([x + offset[0], y + offset[1], width, height]);
            }
        });
        canvas.addEventListener('pointerdown', event => {
            if (!event.isPrimary || event.button !== 0 || event.target.closest('[data-map-id]')) return;
            drag = {id: event.pointerId, x: event.clientX, y: event.clientY};
            canvas.setPointerCapture(drag.id);
            canvas.classList.add('customer-map-dragging');
        });
        canvas.addEventListener('pointermove', event => {
            if (drag?.id !== event.pointerId) return;
            const [x, y, width, height] = bounds;
            const scale = canvas.getScreenCTM().a;
            updateBounds([x - (event.clientX - drag.x) / scale, y - (event.clientY - drag.y) / scale, width, height]);
            drag.x = event.clientX;
            drag.y = event.clientY;
        });
        canvas.addEventListener('lostpointercapture', () => {
            drag = null;
            canvas.classList.remove('customer-map-dragging');
        });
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
