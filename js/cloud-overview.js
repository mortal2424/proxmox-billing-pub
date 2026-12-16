const expenseChart = document.querySelector('.cloud-chart');
const expenseSeries = expenseChart ? JSON.parse(expenseChart.dataset.expenses) : [];
const expenseTotal = document.getElementById('cloud-expense-total');
const periodButtons = document.querySelectorAll('.cloud-periods button');
const currency = new Intl.NumberFormat('ru-RU', { style: 'currency', currency: 'RUB' });
const canvas = document.getElementById('cloud-expense-chart');
let chart;

function renderExpenses(days) {
    const series = expenseSeries.slice(-days);
    if (expenseTotal) expenseTotal.textContent = currency.format(series.reduce((total, [, amount]) => total + amount, 0));
    periodButtons.forEach(button => button.setAttribute('aria-pressed', String(Number(button.dataset.days) === days)));
    if (!canvas || typeof Chart !== 'function') return;

    const colors = getComputedStyle(document.body);
    const data = {
        labels: series.map(([date]) => date),
        datasets: [{
            label: 'Списания',
            data: series.map(([, amount]) => amount),
            borderColor: colors.getPropertyValue('--mint-text').trim() || '#009d89',
            backgroundColor: colors.getPropertyValue('--workspace-tint').trim() || '#00a69022',
            tension: 0.25,
            pointRadius: 0,
            pointHitRadius: 10,
            fill: true,
        }],
    };
    const axis = { ticks: { color: colors.getPropertyValue('--workspace-muted').trim() || '#526276', maxTicksLimit: 8 } };
    if (chart) chart.destroy();
    chart = new Chart(canvas, {
        type: 'line',
        data,
        options: {
            maintainAspectRatio: false,
            animation: false,
            plugins: { legend: { display: false } },
            scales: { x: axis, y: { ...axis, beginAtZero: true } },
        },
    });
}

let days = 30;
periodButtons.forEach(button => button.addEventListener('click', () => {
    days = Number(button.dataset.days);
    renderExpenses(days);
}));
document.getElementById('portal-theme')?.addEventListener('click', () => renderExpenses(days));
renderExpenses(days);

const search = document.getElementById('cloud-guest-search');
const guests = document.querySelectorAll('.cloud-guest');
const empty = document.getElementById('cloud-guest-empty');
search?.addEventListener('input', () => {
    const query = search.value.trim().toLocaleLowerCase('ru-RU');
    let matches = 0;
    guests.forEach(row => {
        row.hidden = !row.textContent.toLocaleLowerCase('ru-RU').includes(query);
        if (!row.hidden) matches++;
    });
    if (empty) empty.hidden = matches > 0;
});
