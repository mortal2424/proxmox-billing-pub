(() => {
    const byId = id => document.getElementById(id);
    const rows = [...document.querySelectorAll('[data-monitor-guest]')];
    const search = byId('monitor-search');
    const detail = byId('monitor-detail');
    const history = byId('monitor-charts');
    const prev = byId('monitor-prev');
    const next = byId('monitor-next');
    const message = byId('monitor-message');
    const period = byId('monitor-period');
    const prefetched = new Set();
    let page = 0;
    let selected;
    let pending;
    let charts = [];

    const percent = value => Number.isFinite(value) ? Math.round(value) + '%' : '—';
    function showMetric(row, metric, value) {
        const cell = row.querySelector(`[data-metric="${metric}"]`);
        cell.querySelector('span').textContent = percent(value);
        const bar = cell.querySelector('progress');
        bar.hidden = !Number.isFinite(value);
        if (!bar.hidden) bar.value = Math.max(0, Math.min(value, 100));
        if (row === selected) byId('monitor-live-' + metric).textContent = percent(value);
    }

    const metricsUrl = row => '?guest_id=' + row.dataset.monitorGuest + '&type=' + row.dataset.kind;
    async function fetchLatest(row) {
        if (prefetched.has(row)) return;
        prefetched.add(row);
        try {
            const data = await fetch('/api/get_latest_metrics.php' + metricsUrl(row)).then(response => response.json());
            if (!data.success) return;
            const {cpu_usage, mem_usage, mem_total} = data.data;
            showMetric(row, "cpu", cpu_usage);
            showMetric(row, "ram", mem_usage / mem_total * 100);
        } catch {
            prefetched.delete(row);
        }
    }

    function renderPage() {
        const filter = search.value.trim().toLocaleLowerCase('ru-RU');
        const matches = rows.filter(row => row.textContent.toLocaleLowerCase('ru-RU').includes(filter));
        const count = Math.ceil(matches.length / 12);
        page = Math.max(0, Math.min(page, count - 1));
        const visible = new Set(matches.slice(page * 12, page * 12 + 12));
        rows.forEach(row => {
            row.hidden = !visible.has(row);
            if (!row.hidden) fetchLatest(row);
        });
        prev.disabled = page === 0;
        next.disabled = page + 1 >= count;
        byId('monitor-page').textContent = count ? (page + 1) + ' / ' + count : '';
        byId('monitor-empty').hidden = matches.length > 0;
    }

    async function loadHistory() {
        pending?.abort();
        pending = new AbortController();
        history.hidden = true;
        message.textContent = 'Загрузка метрик…';
        const endpoint = selected.dataset.kind === 'lxc' ? 'get_lxc_metrics.php' : 'get_vm_metrics.php';
        try {
            const response = await fetch('/api/' + endpoint + metricsUrl(selected) + '&timeframe=' + period.value, {signal: pending.signal});
            const data = await response.json();
            if (!response.ok || !data.success || typeof Chart !== 'function') throw new Error();
            charts.forEach(chart => chart.destroy());
            history.hidden = false;
            const label = new Intl.DateTimeFormat('ru-RU', {day:'numeric', month:'short', hour:'2-digit', minute:'2-digit'});
            charts = [['monitor-cpu', data.cpuData], ['monitor-ram', data.memData.map((value, index) =>
                value === null || !data.memTotalData[index] ? null : 100 * value / data.memTotalData[index])]].map(([id, values]) =>
                new Chart(byId(id), {
                    type: 'line',
                    data: { labels: data.timestamps.map(value => label.format(value)), datasets: [
                        {data: values, borderColor: '#009d89', backgroundColor: '#00a69022', fill:true, pointRadius:0, tension:.2}
                    ] },
                    options: {maintainAspectRatio:false, plugins:{legend:{display:false}}, scales:{x:{ticks:{maxTicksLimit:5}},y:{min:0,ticks:{callback:percent}}}}
                }));
            message.textContent = '';
        } catch (error) {
            if (error.name !== 'AbortError') message.textContent = 'За выбранный период метрики недоступны.';
        }
    }

    rows.forEach(row => row.querySelector('button').addEventListener('click', event => {
        selected?.querySelector('button').setAttribute('aria-expanded', 'false');
        selected = row;
        event.currentTarget.setAttribute('aria-expanded', 'true');
        byId('monitor-title').textContent = event.currentTarget.textContent.trim();
        for (const metric of ['cpu', 'ram']) {
            byId('monitor-live-' + metric).textContent = row.querySelector(`[data-metric="${metric}"] span`).textContent;
        }
        detail.hidden = false;
        loadHistory();
    }));
    byId('monitor-close').addEventListener('click', () => {
        pending?.abort();
        detail.hidden = true;
        const button = selected.querySelector('button');
        button.setAttribute('aria-expanded', 'false');
        button.focus();
    });
    period.addEventListener('change', loadHistory);
    prev.addEventListener('click', () => { page--; renderPage(); });
    next.addEventListener('click', () => { page++; renderPage(); });
    search.addEventListener('input', () => { page = 0; renderPage(); });
    renderPage();
    if (window.matchMedia('(min-width: 1100px)').matches) rows[0]?.querySelector('button').click();
})();
