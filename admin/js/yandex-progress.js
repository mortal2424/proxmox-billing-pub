(() => {
    const el = name => document.getElementById('yd-' + name);
    let timer, loading = false;
    async function update() {
        clearTimeout(timer);
        if (loading || document.hidden) return;
        loading = true;
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 10000);
        let delay = 3000;
        try {
            const response = await fetch('/admin/yandex_disk.php?view=progress', {
                cache: 'no-store', credentials: 'same-origin', signal: controller.signal
            });
            if (response.status === 403 || response.status === 401 || response.redirected) {
                el('warning').textContent = 'Для обновления статуса войдите в панель заново.';
                el('warning').hidden = false;
                delay = 0;
                return;
            }
            if (!response.ok) throw new Error();
            const state = await response.json();
            if (!Number.isFinite(state.total) || !Number.isFinite(state.bytes)) throw new Error();
            el('progress').max = Math.max(1, state.total);
            el('progress').value = state.bytes;
            el('transfer').hidden = !state.total;
            for (const name of ['message', 'percent', 'details', 'updated']) {
                if (el(name).textContent !== state[name]) el(name).textContent = state[name];
            }
            el('warning').hidden = true;
        } catch {
            delay = 10000;
            el('warning').textContent = 'Статус временно недоступен. Повторим через 10 секунд.';
            el('warning').hidden = false;
        } finally {
            clearTimeout(timeout);
            loading = false;
            if (delay && !document.hidden) timer = setTimeout(update, delay);
        }
    }
    document.addEventListener('visibilitychange', update);
    el('refresh').addEventListener('click', event => {
        event.preventDefault();
        update();
    });
    update();
})();
