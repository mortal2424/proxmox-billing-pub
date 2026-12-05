document.querySelectorAll('[data-record-list]').forEach(list => {
    const search = list.querySelector('[data-record-search]');
    const filters = Array.from(list.querySelectorAll('[data-record-filter]'));
    const rows = Array.from(list.querySelectorAll('[data-record-row]'));
    const empty = list.querySelector('[data-record-empty]');

    function filterRows() {
        const query = search.value.trim().toLocaleLowerCase();
        let matches = 0;
        for (const row of rows) {
            const matchesText = row.textContent.toLocaleLowerCase().includes(query);
            const matchesFilters = filters.every(filter =>
                !filter.value || row.dataset[filter.dataset.recordFilter] === filter.value
            );
            row.hidden = !(matchesText && matchesFilters);
            matches += Number(!row.hidden);
        }
        if (empty) empty.hidden = matches > 0 || rows.length === 0;
    }

    search?.addEventListener('input', filterRows);
    filters.forEach(filter => filter.addEventListener('change', filterRows));
    if (search) filterRows();
});

const recordTabs = document.querySelector('.aw-record-tabs');
if (recordTabs) {
    const tabs = Array.from(recordTabs.querySelectorAll('[data-record-tab]'));

    function selectRecordTab(selected) {
        for (const tab of tabs) {
            const active = tab === selected;
            tab.setAttribute('aria-pressed', String(active));
            document.getElementById(tab.dataset.recordTab).hidden = !active;
        }
    }

    if (tabs.every(tab => document.getElementById(tab.dataset.recordTab))) {
        recordTabs.hidden = false;
        for (const tab of tabs) tab.addEventListener('click', () => selectRecordTab(tab));
        selectRecordTab(tabs[0]);
    }
}
