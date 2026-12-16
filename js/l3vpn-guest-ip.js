(() => {
    const forms = [...document.querySelectorAll('[data-vpn-ip]')];
    async function check(form) {
        const message = form.querySelector('small');
        const button = form.querySelector('button');
        const params = new URLSearchParams({network:form.elements.network_id.value,guest:form.elements.vm_id.value});
        try {
            const response = await fetch('/api/l3vpn_guest_ip.php?'+params, {cache:'no-store'});
            if (!response.ok) throw new Error();
            const result = await response.json();
            message.textContent=result.text;
            button.hidden=!result.available;
            if (result.pending) setTimeout(()=>check(form),5000);
        } catch {
            message.textContent='Не удалось получить IP. Обновите страницу.';
        }
    }
    for (const form of forms) check(form);
})();
