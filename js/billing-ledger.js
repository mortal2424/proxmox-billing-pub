(() => {
    const search = document.getElementById('billing-payment-search');
    const status = document.getElementById('billing-payment-status');
    const empty = document.getElementById('billing-payment-empty');
    const payments = [...document.querySelectorAll('[data-payment-status]')];

    function filterPayments() {
        const text = search.value.trim().toLocaleLowerCase('ru-RU');
        let visible = 0;
        for (const row of payments) {
            row.hidden = !row.textContent.toLocaleLowerCase('ru-RU').includes(text) ||
                (status.value !== '' && row.dataset.paymentStatus !== status.value);
            if (!row.hidden) visible++;
        }
        if (empty) empty.hidden = visible > 0;
    }

    search.addEventListener('input', filterPayments);
    status.addEventListener('change', filterPayments);

    const tabs = document.querySelector('.billing-history .history-tabs');
    tabs?.addEventListener('click', event => {
        const tab = event.target.closest('[data-tab]');
        if (tab) document.getElementById('billing-ledger-filters').hidden = tab.dataset.tab !== 'payments';
    });
})();
