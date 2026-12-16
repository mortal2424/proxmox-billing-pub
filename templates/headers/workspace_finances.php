<?php
$query = $pdo->prepare('SELECT amount, created_at FROM payments WHERE user_id = ? ORDER BY id DESC LIMIT 1');
$query->execute([$financeUserId]);
$lastPayment = $query->fetch();

$date = new DateTimeImmutable('today');
$query = $pdo->prepare("SELECT DATE(created_at) AS day, SUM(amount) AS amount
    FROM transactions WHERE user_id = ? AND type = 'debit' AND created_at >= ?
    GROUP BY DATE(created_at)");
$query->execute([$financeUserId, $date->modify('-89 days')->format('Y-m-d')]);
$debits = $query->fetchAll(PDO::FETCH_KEY_PAIR);
$expenseSeries = [];
for ($daysAgo = 89; $daysAgo >= 0; $daysAgo--) {
    $day = $date->modify("-$daysAgo days");
    $expenseSeries[] = [$day->format('d.m'), (float) ($debits[$day->format('Y-m-d')] ?? 0)];
}

$financeMoney = static fn ($value) => number_format((float) $value, 2, ',', ' ') . ' ₽';
?>
<?php if (!empty($focusView)):
    $focusDaily = array_sum(array_column(array_slice($expenseSeries, -8, 7), 1)) / 7;
    if ($focusDaily > 0): ?>
    <aside class="focus-estimate">
        <strong>Основного баланса хватит примерно на <?= number_format(max(0, (float)$user['balance']) / $focusDaily, 1, ',', ' ') ?> дн.</strong>
        <span>Средние списания за 7 полных дней — <?= $financeMoney($focusDaily) ?> в сутки. Бонусы не учитываются.</span>
        <a href="/templates/billing.php#topup">Пополнить баланс →</a>
    </aside>
    <?php endif; endif; ?>
<?php if (!empty($newOverview)): ?><div class="ui-wallet"><?php endif ?>
<section class="cloud-panel cloud-finances" aria-labelledby="cloud-billing">
    <header class="cloud-section-head cloud-balance">
        <div>
            <h2 id="cloud-billing">Баланс</h2>
            <strong><?= $financeMoney($user['balance']) ?></strong>
        </div>
        <a class="cloud-primary" href="/templates/billing.php#payment-form">Пополнить</a>
    </header>
    <dl class="cloud-money">
        <div><dt><i class="fas fa-gift" aria-hidden="true"></i> Бонусы</dt><dd><?= $financeMoney($user['bonus_balance']) ?></dd></div>
        <div><dt><i class="fas fa-credit-card" aria-hidden="true"></i> Последний платёж<?= $lastPayment ? ' · ' . date('d.m.Y', strtotime($lastPayment['created_at'])) : '' ?></dt><dd><?= $lastPayment ? $financeMoney($lastPayment['amount']) : '—' ?></dd></div>
    </dl>
</section>
<?php if (!empty($newOverview)): ?>
    <?php require __DIR__ . '/interface_activity.php'; ?>
</div>
<?php endif ?>
<section class="cloud-panel cloud-expenses" aria-labelledby="cloud-expenses-title">
    <header class="cloud-section-head">
        <div>
            <h2 id="cloud-expenses-title">Расходы</h2>
            <strong id="cloud-expense-total" aria-live="polite"><?= $financeMoney(array_sum(array_column(array_slice($expenseSeries, -30), 1))) ?></strong>
        </div>
        <div class="cloud-periods" aria-label="Период расходов">
            <?php foreach ([7, 30, 90] as $period): ?>
                <button type="button" data-days="<?= $period ?>" aria-pressed="<?= $period === 30 ? 'true' : 'false' ?>"><?= $period ?> дней</button>
            <?php endforeach; ?>
        </div>
    </header>
    <div class="cloud-chart" data-expenses="<?= htmlspecialchars(json_encode($expenseSeries), ENT_QUOTES, 'UTF-8') ?>">
        <canvas id="cloud-expense-chart" role="img" aria-label="Ежедневные списания"></canvas>
    </div>
</section>

