(() => {
    const zone = document.querySelector('[name="zone_id"]');
    const network = document.getElementById('private-network-select');
    if (!zone || !network) return;
    const refresh = () => {
        const primary=document.getElementById('network-select');
        network.disabled=Boolean(primary?.value.startsWith('private:'));
        if(network.disabled)network.value='0';
        network.title=network.disabled?'Основной адаптер уже подключён к приватной сети. Внешний адаптер не создаётся.':'Дополнительная сеть на хосте ресурса';
        network.options[0].textContent=network.disabled?'Только основная приватная сеть':'Без дополнительной сети';
        for (const option of network.options) {
            if (!option.dataset.zone) continue;
            option.disabled = option.dataset.zone !== zone.value;
            option.hidden = option.disabled;
            if (option.disabled && option.selected) network.value = '0';
        }
    };
    zone.addEventListener('change', refresh);
    document.getElementById('network-select')?.addEventListener('change',refresh);
    refresh();
})();
