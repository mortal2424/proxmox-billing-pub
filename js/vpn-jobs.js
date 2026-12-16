(() => {
    const list = document.querySelector('#vpn-jobs');
    async function poll() {
        if (!list.querySelector('[data-busy="1"]')) return;
        try {
            const response = await fetch('/templates/my_networks.php?vpn_jobs=1', {cache:'no-store'});
            if (response.redirected || response.status === 401) return;
            if (!response.ok) throw Error();
            for (const job of await response.json()) {
                const row = list.querySelector('[data-job="'+job.id+'"][data-busy="1"]');
                if (!row) continue;
                row.querySelector('span').textContent = job.status;
                if (job.busy) continue;
                row.dataset.busy = '0';
                if (job.ticket) {
                    const ticket = document.createElement('a');
                    ticket.href = '/templates/support.php?ticket_id='+job.ticket;
                    ticket.textContent = 'Тикет №'+job.ticket;
                    row.append(' ',ticket);
                }
                const reload = document.createElement('a');
                reload.href = '/templates/my_networks.php#pn-vpn-heading';
                reload.textContent = 'Обновить список сетей';
                row.append(' · ',reload);
            }
        } catch { /* Retry transient failures without resetting the user's form. */ }
        setTimeout(poll,5000);
    }
    setTimeout(poll,5000);
})();
