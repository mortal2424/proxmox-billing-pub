(() => {
    const form = document.getElementById('db-config');
    if (!form) return;
    const network = form.elements.network, engine = form.elements.engine;
    function update() {
        const available = (network.selectedOptions[0]?.dataset.engines || '').split(',');
        for (const option of engine.options) option.disabled = !available.includes(option.value);
        if (!available.includes(engine.value)) engine.value = [...engine.options].find(o => !o.disabled)?.value || '';
    }
    network.addEventListener('change', update);
    update();
})();
document.querySelectorAll('[data-db-copy]').forEach(button => {
    button.onclick = async () => {
        const input = new FormData(button.form);
        input.set('action','reveal');
        button.disabled = true;
        try {
            const response = await fetch('/templates/databases.php', {method:'POST',body:input,cache:'no-store',redirect:'error'});
            const data = await response.json();
            if (!response.ok || !data.password) throw new Error();
            await navigator.clipboard.writeText(data.password);
            button.textContent = 'Пароль скопирован';
        } catch {
            button.textContent = 'Не удалось скопировать';
        } finally {
            button.disabled = false;
            setTimeout(()=>{button.textContent='Копировать пароль';},3000);
        }
    };
});
