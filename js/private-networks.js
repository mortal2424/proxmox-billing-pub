document.querySelectorAll('form[data-confirm]').forEach(form => form.addEventListener('submit', event => {
    if (!window.confirm(form.dataset.confirm)) event.preventDefault();
}));
document.querySelectorAll('.private-networks form').forEach(form => form.addEventListener('submit', event => {
    if (event.defaultPrevented) return;
    const button = event.submitter;
    if (button) { button.disabled = true; button.textContent = 'Выполняется…'; }
}));

const externalRows = Array.from(document.querySelectorAll('[data-external-network]'));
async function loadExternalNetworks() {
    while (externalRows.length) {
        const row = externalRows.shift();
        const status = row.querySelector('[data-network-status]');
        try {
            const response = await fetch('/api/get_external_network.php?id=' + encodeURIComponent(row.dataset.externalNetwork));
            if (!response.ok) throw new Error('Network details unavailable');
            const info = await response.json();
            if (info.private) {
                row.remove();
                continue;
            }
            if (info.error) throw new Error(info.error);
            row.querySelector('[data-network-name]').textContent = info.name + (info.vlan ? ' · VLAN ' + info.vlan : '');
            row.querySelector('[data-network-mac]').textContent = 'MAC: ' + (info.mac || '—');
            row.querySelector('[data-network-ips]').textContent = 'IP: ' + (info.ip || 'нет подтверждённых адресов');
            status.textContent = '';
        } catch {
            status.textContent = 'Данные интерфейса недоступны';
        }
    }
}

for (let i = 0; i < Math.min(3, externalRows.length); i++) loadExternalNetworks();
