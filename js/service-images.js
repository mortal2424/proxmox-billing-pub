(() => {
    const form = document.getElementById('image-upload');
    if (!form) return;
    document.querySelectorAll('#image-catalog [data-ask]').forEach(button => {
        button.onclick = () => window.confirm(button.dataset.ask);
    });
    const policy = document.getElementById('image-policy');
    if (policy) {
        const choice = policy.elements.namedItem('default');
        const update = () => {
            for (const field of policy.querySelectorAll('[data-release]')) {
                choice.querySelector('option[value="' + field.dataset.release + '"]').disabled = field.value !== 'stable';
            }
            if (choice.selectedOptions[0]?.disabled) choice.value = '';
            choice.setCustomValidity(choice.value ? '' : 'Выберите стабильную версию для новых нод.');
        };
        policy.addEventListener('change', update);
        update();
    }
    const fleet = document.getElementById('fleet-images');
    fleet.onsubmit = () => window.confirm('Применить ' + fleet.querySelector('button').dataset.title + ' ' + fleet.elements.version.value +
        ' на всех нодах (' + fleet.querySelector('button').dataset.count +
        ')? Выбор заменит предыдущие задания. Работающие ВМ останутся без изменений.');
    document.getElementById('image-refresh').onclick = e => {
        e.preventDefault();
        location.hash = 'image-catalog';
        location.reload();
    };
    form.onsubmit = async e => {
        e.preventDefault();
        const file = document.getElementById('image-file').files[0];
        const bar = document.getElementById('image-progress');
        const result = document.getElementById('image-result');
        const button = form.querySelector('button');
        if (!file || !file.size || file.size > 2147483648) {
            result.textContent = 'Выберите архив размером до 2 ГиБ.';
            return;
        }
        const data = new FormData(form);
        data.set('total', file.size);
        button.disabled = true;
        bar.hidden = false;
        bar.value = 0;
        let offset = 0;
        try {
            while (offset < file.size) {
                const end = Math.min(offset + 1048576, file.size);
                data.set('chunk', file.slice(offset, end), 'part.bin');
                data.set('offset', offset);
                result.textContent = end === file.size ? 'Проверяем SHA-256…' : 'Загружено ' + bar.value + '%';
                const response = await fetch(form.action, {method:'POST',body:data});
                const reply = await response.json();
                if (!response.ok || reply.offset !== end) throw new Error(reply.error || 'Ошибка передачи файла.');
                offset = end;
                bar.value = Math.floor(offset / file.size * 100);
            }
            location.hash = 'image-catalog';
            location.reload();
        } catch (err) {
            result.textContent = err instanceof SyntaxError ? 'Обновите страницу и повторите загрузку.' : err.message;
            button.disabled = false;
        }
    };
})();
