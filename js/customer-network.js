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
                id, uplink: true, name: first.label, vlan: first.vlan, kind: 'external',
                segments: [{node: first.node, zone: first.zone, state: 'ready', ports: connections}],
            });
        }
        const visible = [];
        for (const network of networks) {
            if (kind.value && network.kind !== kind.value) continue;
            const networkMatches = match(network.name, network.subnet, network.vlan, (network.uplink || network.nat) && 'Интернет');
            const segments = [];
            for (const segment of network.segments) {
                const links = segment.ports
                    .map(port => network.kind === 'external' ? port : livePrivatePort(segment, port))
                    .filter(port => networkMatches || match(locationLabel(segment), data.resources[port.guest].name, data.resources[port.guest].routerOS && "MikroTik CHR", portText(port)));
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
        router: 'M3 8h18v9H3zM6 12h4m-2-2 2 2-2 2m10-2h-4m2-2-2 2 2 2M6 8V4m12 4V4',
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

    function updateBounds(next = [0, 0, 1500, mapHeight]) {
        bounds = next;
        canvas.setAttribute('viewBox', bounds.join(' '));
    }

    function zoomMap(scale) {
        const [x, y, width, height] = bounds;
        const ratio = Math.min(1500 * 2 / width, Math.max(280 / width, scale));
        updateBounds([x + width * (1 - ratio) / 2, y + height * (1 - ratio) / 2, width * ratio, height * ratio]);
    }

    function planet(shape) {
        // Original vector globe, with a shaded ocean and simplified land masses.
        const gradient = svg('radialGradient',{id:'ocean',cx:'32%',cy:'24%',r:'82%'});
        for (const [offset,color] of [['0%','#98e8ff'],['52%','#278fd3'],['100%','#114588']]) {
            gradient.append(svg('stop',{offset,'stop-color':color}));
        }
        const defs = svg('defs',{});
        defs.append(gradient);
        const earth = svg('g',{transform:'scale(1.8)'});
        earth.append(svg('path',{fill:'#7de1b2',d:'M-20 -11 Q-16 -20 -6 -22 L-4 -18 -10 -15 -8 -11 -13 -8 -13 -3 -9 1 -12 2 -18 -4 Z M-10 1 L-5 0 1 5 -3 11 -6 13 -8 20 -10 16 -9 10 -13 5 Z M-3 -22 L4 -22 2 -17 -2 -15Z M4 -13 L9 -18 16 -14 20 -10 14 -7 17 -2 12 -4 8 -9 4 -7 1 -9Z M3 -6 L9 -6 12 -1 17 0 13 6 10 14 6 12 5 5 0 4 -2 -1Z M15 11 L19 7 20 11 16 15 13 14Z'}));
        earth.append(svg('path',{fill:'none',stroke:'#fff','stroke-opacity':.34,'stroke-width':.7,d:'M-23 0H23 M-20 -11Q0 -5 20 -11 M-20 11Q0 5 20 11 M0 -23C-16 -12 -16 12 0 23C16 12 16 -12 0 -23'}));
        shape.append(defs,earth);
    }

    const positions = new Map();
    const storageKey = 'hv-network-layout-v1:' + map?.dataset.owner;
    if (map) {
        try {
            for (const [id,point] of JSON.parse(localStorage.getItem(storageKey) || '[]')) {
                if (Number.isFinite(point.x) && Number.isFinite(point.y)) positions.set(id,point);
            }
        } catch { /* Storage may be unavailable. */ }
    }
    let edges = [];
    function drawEdge({left,right,path}) {
        const mid = (left.x+right.x)/2;
        const y = (left.y+right.y)/2;
        const controls = left.kind!=='vpn' && Math.abs(left.x-right.x) > Math.abs(left.y-right.y)
            ? [mid,left.y,mid,right.y] : [left.x,y,right.x,y];
        path.setAttribute('d','M'+left.x+','+left.y+' C'+controls.join(' ')+' '+right.x+' '+right.y);
    }
    function moveNode(id,x,y) {
        const node = mapNodes.get(id);
        if (!node) return;
        node.x = Math.max(80,Math.min(1420,x));
        node.y = Math.max(48,Math.min(mapHeight-75,y));
        node.shape.setAttribute('transform','translate('+node.x+' '+node.y+')');
        positions.set(id,{x:node.x,y:node.y});
        for (const edge of edges) if (edge.left===node || edge.right===node) drawEdge(edge);
    }
    function savePositions() {
        try { localStorage.setItem(storageKey,JSON.stringify([...positions])); } catch { /* Session only. */ }
    }

    function selectMapNode(id) {
        selection = mapNodes.has(id) ? id : null;
        for (const [key, node] of mapNodes) node.shape.setAttribute('aria-pressed', String(key === selection));
        const highlighted = new Set();
        const visited = new Set();
        function trace(node,from) {
            if (!node || visited.has(node)) return;
            visited.add(node);
            for (const edge of edges) {
                const other = edge.left===node ? edge.right : edge.right===node ? edge.left : null;
                if (!other || other===from) continue;
                if (from && edge.right===node && !node.guest && other.icon!=='internet') continue;
                if (from && node.guest && !other.links.some(link=>link.network.uplink)) continue;
                if (from && node.kind && other.guest && other.icon!=='router') continue;
                highlighted.add(edge);
                if (other.icon!=='internet' && (!other.guest || other.icon==='router')) trace(other,node);
            }
        }
        const picked=mapNodes.get(selection);
        if (picked?.route?.paths) {
            for (const route of picked.route.paths) {
                const link=picked.links.find(l=>l.port.slot===route.slot && l.port.state==='ready');
                if (!link) continue;
                const network=mapNodes.get('network:'+link.network.id);
                const router=route.router && mapNodes.get('guest:'+route.router);
                for (const edge of edges) {
                    if (edge.left===network && (edge.right===picked || edge.right===router)) highlighted.add(edge);
                    if (edge.right===network && edge.left.icon==='internet') highlighted.add(edge);
                    if (router && edge.right===router && edge.left.links.some(l=>l.network.uplink)) {
                        highlighted.add(edge);
                        for (const wan of edges) if (wan.right===edge.left && wan.left.icon==='internet') highlighted.add(wan);
                    }
                }
            }
        } else trace(picked,null);
        for (const edge of edges) {
            edge.path.classList.toggle('is-path',highlighted.has(edge));
            edge.path.classList.toggle('is-muted',!!selection && !highlighted.has(edge));
        }
        details.hidden = selection === null;
        details.replaceChildren();
        if (selection === null) return;
        const node = mapNodes.get(selection);
        details.append(element('h2', '', node.name), element('p', 'pn-muted', node.metadata));
        if (node.guest) details.append(resourceLink({guest: node.guest}));
        if (node.route?.enroll) {
            const enroll=element('button','pn-button','Подключить проверку CHR');
            enroll.type='button';
            enroll.onclick=async()=>{
                if (!confirm('Создать команду для RouterOS? Предыдущий ключ для отчётов этой ВМ перестанет работать.')) return;
                enroll.disabled=true;
                try {
                    const response=await fetch('/api/guest_route.php',{method:'POST',cache:'no-store',
                        body:new URLSearchParams({id:node.guest,csrf:map.dataset.csrf,action:'enroll'})});
                    const {command}=await response.json();
                    if (!response.ok || !command) throw Error();
                    const field=element('textarea');
                    field.readOnly=true;
                    field.rows=5;
                    field.style.width='100%';
                    field.value=command;
                    field.onclick=()=>field.select();
                    enroll.replaceWith(element('p','pn-muted','Скопируйте команду в терминал RouterOS. Она содержит личный ключ отчётов. Если задание HomeVlad-Internet уже существует, удалите его перед заменой. Проверка выполняется каждую минуту.'),field);
                    field.select();
                } catch {
                    enroll.textContent='Повторить подключение';
                    enroll.disabled=false;
                }
            };
            details.append(enroll);
        }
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
        const isRouter = id => data.resources[id]?.routerOS;
        const routers = new Map();
        for (const {network,links} of rows) {
            if (network.uplink) for (const {port} of links) {
                if (isRouter(port.guest)) routers.set(Number(port.guest),network);
            }
        }
        const buckets = new Map();
        function place(id,x,node) {
            if (!buckets.has(x)) buckets.set(x,[]);
            buckets.get(x).push([id,node]);
        }
        const via = new Map();
        for (const {network,links} of rows) {
            const external = network.kind==='external';
            const router = links.find(({port}) => routers.has(Number(port.guest)));
            const transit = router && !external && !network.nat;
            if (transit) {
                for (const {port} of links) {
                    if (isRouter(port.guest)) continue;
                    const id = Number(port.guest);
                    if (!via.has(id)) via.set(id,[]);
                    via.get(id).push({router:Number(router.port.guest),network});
                }
            }
            const x = network.uplink ? (router ? 925 : 570) : network.nat ? 570 :
                transit ? 1235 : network.kind==='vpn' ? 750 : external ? 400 : 225;
            const locations = [...new Set(network.segments.map(locationLabel).filter(Boolean))];
            place('network:'+network.id,x,{
                kind:network.kind, icon:network.nat?'nat':network.kind,name:network.name,
                hint:network.nat?'NAT на хосте':[labels[network.kind],external && network.segments[0].node].filter(Boolean).join(' · '),
                metadata:[networkMetadata(network),locations.join(', ')].filter(Boolean).join(' · '),links,
            });
        }
        for (const [guest,links] of byGuest) {
            const resource=data.resources[guest];
            const type=isRouter(guest)?'MikroTik CHR':resource.type==='lxc'?'LXC':'ВМ';
            const routes=via.get(guest)||[];
            const direct=links.some(l=>l.network.uplink||l.network.nat);
            const x=isRouter(guest)?1080:direct?385:routes.length?1400:95;
            const route=routeState(guest);
            const possible=route.state==='online'?[]:routes.map(r=>'Возможный выход через '+data.resources[r.router].name+' ('+r.network.name+')');
            place('guest:'+guest,x,{
                guest,icon:isRouter(guest)?'router':resource.type,name:resource.name,
                route,hint:route.label,
                metadata:[type,resource.zone,resource.node,route.detail,...possible].filter(Boolean).join(' · '),links,
            });
        }
        const largest=Math.max(1,...[...buckets.values()].map(items=>items.length));
        mapHeight=Math.max(570,largest*112+240,((buckets.get(400)?.length||0)+(buckets.get(385)?.length||0))*115+75);
        if (!bounds || previousHeight!==mapHeight) updateBounds();
        mapNodes.clear();
        const center=mapHeight/2;
        if (rows.length || byGuest.size) mapNodes.set('internet',{
            x:750,y:center,icon:'internet',name:'Интернет',hint:'',links:[],
            metadata:'Интернет-пулы и NAT. Линии показывают возможный выход, а не результат проверки связи.',
        });
        for (const [x,items] of buckets) items.forEach(([id,node],i)=>{
            let y=center-20+(i-(items.length-1)/2)*112;
            if (x===750) y=i%2 ? center-162-Math.floor(i/2)*112 : center+184+Math.floor(i/2)*112;
            if (x===400) y=64+i*108;
            if (x===385) y=mapHeight-85-(items.length-i-1)*115;
            if (x===225) y=mapHeight-85-i*108;
            if (x===95) y=64+i*108;
            const saved=positions.get(id);
            mapNodes.set(id,{...node,x:saved?.x??x,y:saved?Math.max(48,Math.min(mapHeight-75,saved.y)):y});
        });
        edges=[];
        const layer=svg('g',{});
        const wires=svg('g',{'aria-hidden':'true'});
        function wire(left,right,kind,confirmed) {
            const path=svg('path',{class:'customer-map-wire network-'+kind+(confirmed?'':' network-unconfirmed')});
            const edge={left,right,path};
            edges.push(edge);
            drawEdge(edge);
            wires.append(path);
        }
        for (const {network,links} of rows) {
            const origin=mapNodes.get('network:'+network.id);
            if (network.nat || network.uplink) wire(mapNodes.get('internet'),origin,network.kind,
                network.nat || links.some(link=>link.port.state==='ready'));
            for (const [guest,connections] of groupsBy(links.map(link=>link.port),'guest')) {
                wire(origin,mapNodes.get('guest:'+guest),network.kind,connections.every(port=>port.state==='ready'));
            }
        }
        for (const [id, node] of mapNodes) {
            const shape = svg('g', {
                class: 'customer-map-node network-' + (node.kind || node.icon),
                transform: `translate(${node.x} ${node.y})`, role: 'button', tabindex: 0,
                'aria-label': node.name + ' · ' + node.hint, 'data-map-id': id,
            });
            const name = [...node.name];
            shape.append(svg('title', {}, node.name + ' · ' + node.hint), svg('circle', {r: node.icon==='internet'?43:24}));
            if (node.icon==='internet') planet(shape);
            else shape.append(svg('path', {d: mapIcons[node.icon], transform: 'translate(-12 -12)', class: 'customer-map-icon'}));
            shape.append(svg('text', {x: 0, y: node.icon==='internet'?66:44, class: 'customer-map-label'}, name.length > 25 ? name.slice(0, 24).join('') + '…' : node.name));
            const tip = shape.querySelector('title');
            tip.textContent = [node.name, node.hint, node.icon === 'internet' ? node.metadata :
                'Перетащите узел мышью или переместите стрелками. Нажмите для просмотра подключений.'].filter(Boolean).join('\n');
            if (node.route) {
                shape.classList.add('route-'+node.route.state);
                tip.textContent += '\n' + node.route.detail + '\n' +
                    (data.resources[node.guest]?.routerOS ? 'Источник — отчёт RouterOS о двух ping-проверках.' : 'Проверка IPv4 по TCP 443.');
                shape.append(svg('circle',{cx:18,cy:-17,r:7,class:'probe-dot'}));
            }
            shape.setAttribute('aria-label',tip.textContent);
            node.shape = shape;
            layer.append(shape);
        }
        if (!mapNodes.size) layer.append(svg('text', {x: 750, y: mapHeight/2, class: 'customer-map-label'}, 'Сети и ресурсы по выбранным условиям не найдены.'));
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
        map.querySelector('[data-map-reset]').onclick = () => {
            positions.clear();
            savePositions();
            selection=null;
            bounds=null;
            render();
        };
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
            if (target && offset) {
                event.preventDefault();
                const id=target.dataset.mapId;
                const node=mapNodes.get(id);
                if (id!=='internet') {
                    moveNode(id,node.x+offset[0]/3,node.y+offset[1]/3);
                    savePositions();
                }
            } else if (event.target === viewport && offset) {
                event.preventDefault();
                const [x, y, width, height] = bounds;
                updateBounds([x + offset[0], y + offset[1], width, height]);
            }
        });
        canvas.addEventListener('pointerdown', event => {
            if (!event.isPrimary || event.button !== 0) return;
            const key=event.target.closest('[data-map-id]')?.dataset.mapId;
            if (key==='internet') return;
            drag = {id: event.pointerId,key, x: event.clientX, y: event.clientY};
            (key ? mapNodes.get(key).shape : canvas).setPointerCapture(drag.id);
            canvas.classList.add('customer-map-dragging');
        });
        canvas.addEventListener('pointermove', event => {
            if (drag?.id !== event.pointerId) return;
            const [x, y, width, height] = bounds;
            const scale = canvas.getScreenCTM().a;
            if (drag.key) {
                const node=mapNodes.get(drag.key);
                if (node) moveNode(drag.key,node.x+(event.clientX-drag.x)/scale,node.y+(event.clientY-drag.y)/scale);
            } else updateBounds([x - (event.clientX - drag.x) / scale, y - (event.clientY - drag.y) / scale, width, height]);
            drag.x = event.clientX;
            drag.y = event.clientY;
        });
        canvas.addEventListener('lostpointercapture', () => {
            if (drag?.key) savePositions();
            drag = null;
            canvas.classList.remove('customer-map-dragging');
        });
    }

    const routeResults = new Map();
    const refresh = map?.querySelector('[data-probe]');
    const report = map?.querySelector('[data-route-report]');

    function routeState(id) {
        const vm = data.resources[id];
        const unknown = detail => ({state:'unknown',label:'Нет данных',detail});
        if (vm.status!=='running') return {...unknown('Ресурс остановлен или приостановлен'), label:'Остановлена'};
        const result = routeResults.get(id);
        if (!result) return {...unknown('Ожидание проверки'),label:'Проверяем…'};
        if (vm.routerOS) {
            const time=result.time ? new Date(result.time*1000).toLocaleTimeString('ru-RU') : '';
            if (Array.isArray(result.ping)) {
                const count=result.ping.filter(n=>n>0).length;
                return {state:count?'online':'offline',label:count?'CHR · есть интернет':'CHR · нет ответа',
                    detail:time+' · Проверка из RouterOS · ICMP · доступно '+count+' из 2'+
                        (count?'':' · Оба адреса не ответили на ping. Возможна фильтрация ICMP.')};
            }
            return {...unknown(result.reason==='stale' ? (time?'Последний отчёт в '+time+' устарел':'Ожидание первого отчёта RouterOS') :
                result.reason==='not_configured'?'Подключите отправку отчётов из RouterOS':'Служба проверки недоступна'),
                label:'CHR · нет данных',enroll:!!result.reason};
        }
        if (!result.samples) return unknown(result.reason==='agent' ?
            (vm.type==='lxc'?'Нужен непривилегированный контейнер с ip и средствами проверки TCP':'Проверьте QEMU Guest Agent и поддержку гостевой ОС') : 'Служба проверки недоступна');
        const successful = result.samples.filter(s=>s.state==='online');
        const time = new Date(result.time*1000).toLocaleTimeString('ru-RU');
        const check = time+' · TCP 443 · доступно '+successful.length+' из 2';
        if (!successful.length) {
            if (result.samples.some(s=>s.state==='unknown')) return unknown('Не удалось определить маршрут · '+time);
            const missing = result.samples.every(s=>s.state==='no_route');
            return {state:'offline',label:missing?'Нет маршрута':'Нет ответа',detail:check+' · '+(missing?'Нет маршрута IPv4':'Обе проверки не прошли. Возможна фильтрация трафика')};
        }
        const paths = successful.map(sample=>{
            const nic = results.get(id)?.privatePorts.find(p=>p.slot===sample.slot);
            let router;
            if (nic && sample.peer) {
                const matches = [...results].filter(([other,ports])=>other!==id &&
                    data.resources[other].routerOS && data.resources[other].status==='running' &&
                    ports.privatePorts.some(p=>p.network===nic.network && p.mac.toUpperCase()===sample.peer));
                if (matches.length===1) router=matches[0][0];
            }
            const text = [sample.slot,sample.gateway && 'шлюз '+sample.gateway,
                router && 'MikroTik '+data.resources[router].name].filter(Boolean).join(' · ');
            return {slot:sample.slot,router,text};
        });
        const via = paths.every(p=>p.router && p.router===paths[0].router);
        return {state:'online', label:(vm.type==='lxc'?'LXC · ':'')+(via?'Через MikroTik':'Есть интернет'),paths,
            detail:[check,...new Set(paths.map(p=>p.text))].filter(Boolean).join(' · ')};
    }

    async function probeAll() {
        if (!refresh || refresh.disabled) return;
        refresh.disabled=true;
        routeResults.clear();
        const ids = Object.keys(data.resources).map(Number).filter(id=>{
            const vm=data.resources[id];
            return ['qemu','lxc'].includes(vm.type) && vm.status==='running';
        });
        let done=0;
        const total=ids.length;
        const update=()=>{ report.textContent='Проверено ресурсов: '+done+' / '+total; };
        update();
        render();
        async function next() {
            while (ids.length) {
                const id=ids.shift();
                try {
                    const response=await fetch('/api/guest_route.php',{method:'POST',cache:'no-store',
                        body:new URLSearchParams({id,csrf:map.dataset.csrf}),signal:AbortSignal.timeout(40000)});
                    routeResults.set(id,response.ok ? await response.json() : {});
                } catch { routeResults.set(id,{}); }
                done++;
                update();
                if (!drag) render();
            }
        }
        await Promise.all([next(),next()]);
        refresh.disabled=false;
        if (!total) report.textContent='Нет работающих ресурсов для проверки';
        if (!drag) render();
    }
    // RouterOS pushes its own measurements. Refresh only those reports here.
    if (refresh && Object.values(data.resources).some(vm=>vm.routerOS)) {
        let reading=false;
        const syncReports=async()=>{
            if (reading || document.hidden || refresh.disabled || map.hidden || drag || details.querySelector('textarea')) return;
            reading=true;
            try {
                for (const [id,vm] of Object.entries(data.resources)) {
                    if (!vm.routerOS || vm.status!=='running') continue;
                    try {
                        const response=await fetch('/api/guest_route.php',{method:'POST',cache:'no-store',
                            body:new URLSearchParams({id,csrf:map.dataset.csrf}),signal:AbortSignal.timeout(10000)});
                        routeResults.set(Number(id),response.ok ? await response.json() : {});
                    } catch { routeResults.set(Number(id),{}); }
                }
                if (!drag && !refresh.disabled && !details.querySelector('textarea')) render();
            } finally { reading=false; }
        };
        setInterval(syncReports,60000);
        document.addEventListener('visibilitychange',syncReports);
    }
    refresh?.addEventListener('click',async ()=>{
        if (refresh.disabled) return;
        refresh.disabled=true;
        report.textContent='Обновляем подключения…';
        results.clear();
        unavailable=0;
        guests.push(...Object.keys(data.resources).map(Number));
        await Promise.all([readPorts(),readPorts(),readPorts()]);
        progress.hidden=!unavailable;
        if (unavailable) progress.textContent='Не удалось проверить адаптеры ресурсов: '+unavailable;
        refresh.disabled=false;
        await probeAll();
    });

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
        if (map) probeAll();
        progress.hidden = unavailable === 0;
        if (unavailable) progress.textContent = 'Не удалось проверить адаптеры ресурсов: ' + unavailable + '. Показаны сохранённые подключения.';
    });
})();
