(() => {
    for (const block of document.querySelectorAll('.fe-settings')) {
        const button = block.querySelector('[data-fetch]');
        const status = block.querySelector('[role=status]');
        const stores = block.querySelector('[data-stores]');
        button.addEventListener('click', async () => {
            button.disabled = true;
            status.textContent = ' Запрашиваем конфигурацию…';
            stores.replaceChildren();
            try {
                const response = await fetch('/admin/get_node_info.php?id=' + encodeURIComponent(block.dataset.node),
                    {cache:'no-store',signal:AbortSignal.timeout(25000)});
                if (!response.ok) throw new Error();
                const data = await response.json();
                const ram = Number(data.stats?.ram_total) / 1024;
                if (!(ram>0 && Number.isSafeInteger(data.cpu_threads) && data.cpu_threads>0)) throw new Error();
                const pools = (data.storages || []).filter(s => s.active && s.total>0);
                block.querySelector('[name=capacity_cpu]').value = data.cpu_threads;
                block.querySelector('[name=capacity_ram]').value = ram.toFixed(2);
                status.textContent = ' CPU и RAM заполнены. Проверьте доступную для продажи ёмкость.';
                for (const pool of pools) {
                    const option = document.createElement('button');
                    option.type = 'button';
                    const gib = (pool.total / (1024 ** 3)).toFixed(2);
                    option.textContent = pool.name + ' · ' + gib + ' ГиБ';
                    option.title = 'Заменить ёмкость диска. Для общего NAS укажите только долю этой ноды вручную.';
                    option.onclick = () => {
                        block.querySelector('[name=capacity_disk]').value = gib;
                        status.textContent = ' Выбрано хранилище ' + pool.name;
                    };
                    stores.append(option);
                }
                status.textContent += pools.length ? ' Выберите диск или укажите ёмкость вручную.' : ' Диск укажите вручную.';
            } catch {
                status.textContent = ' Конфигурация недоступна. Введите ёмкости вручную.';
            } finally {
                button.disabled = false;
            }
        });
    }
})();
