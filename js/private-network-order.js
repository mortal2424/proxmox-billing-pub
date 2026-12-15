(() => {
    const zone = document.querySelector('[name="zone_id"]');
    const network = document.getElementById('private-network-select');
    if (!zone || !network) return;
    const refresh = () => {
        for (const option of network.options) {
            if (!option.dataset.zone) continue;
            option.disabled = option.dataset.zone !== zone.value;
            option.hidden = option.disabled;
            if (option.disabled && option.selected) network.value = '0';
        }
    };
    zone.addEventListener('change', refresh);
    refresh();
})();
