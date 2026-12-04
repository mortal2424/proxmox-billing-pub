<?php
if (!isset($workspaceLite) || !$workspaceLite) {
    http_response_code(404);
    exit;
}

session_start();
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once __DIR__ . '/../includes/guest_card_pricing.php';
require_once __DIR__ . '/../includes/guest_install_image.php';

checkAuth();

$pdo = (new Database())->getConnection();
$userId = (int) $_SESSION['user']['id'];
$query = $pdo->prepare('SELECT balance, bonus_balance, is_admin FROM users WHERE id = ?');
$query->execute([$userId]);
$user = $query->fetch();

$query = $pdo->prepare('SELECT amount, created_at FROM payments WHERE user_id = ? ORDER BY id DESC LIMIT 1');
$query->execute([$userId]);
$lastPayment = $query->fetch();

$guestScope = "FROM vms WHERE user_id = ? AND (status IS NULL OR status <> 'deleted')";
$query = $pdo->prepare("SELECT COUNT(*) AS guests, SUM(status = 'running') AS running,
    SUM(cpu) AS cpu, SUM(ram) AS ram, SUM(disk) AS disk $guestScope");
$query->execute([$userId]);
$usage = $query->fetch();

$query = $pdo->prepare("SELECT v.*, t.price AS tariff_price
    FROM vms v LEFT JOIN tariffs t ON t.id = v.tariff_id
    WHERE v.user_id = ? AND (v.status IS NULL OR v.status <> 'deleted')
    ORDER BY v.created_at DESC, v.id DESC LIMIT 6");
$query->execute([$userId]);
$guests = $query->fetchAll();
annotateGuestCardPrices($pdo, $guests);

$query = $pdo->prepare('SELECT max_vms, max_cpu, max_ram, max_disk FROM user_quotas WHERE user_id = ?');
$query->execute([$userId]);
$quota = $query->fetch();
if (!$quota) {
    $initializeQuota = $pdo->prepare('INSERT INTO user_quotas (user_id) VALUES (?) ON DUPLICATE KEY UPDATE user_id = user_id');
    $initializeQuota->execute([$userId]);
    $query->execute([$userId]);
    $quota = $query->fetch();
}

$date = new DateTimeImmutable('today');
$query = $pdo->prepare("SELECT DATE(created_at) AS day, SUM(amount) AS amount
    FROM transactions WHERE user_id = ? AND type = 'debit' AND created_at >= ?
    GROUP BY DATE(created_at)");
$query->execute([$userId, $date->modify('-89 days')->format('Y-m-d')]);
$debits = $query->fetchAll(PDO::FETCH_KEY_PAIR);
$expenseSeries = [];
for ($daysAgo = 89; $daysAgo >= 0; $daysAgo--) {
    $day = $date->modify("-$daysAgo days");
    $expenseSeries[] = [$day->format('d.m'), (float) ($debits[$day->format('Y-m-d')] ?? 0)];
}

$resources = [
    ['Серверы', 'guests', 'max_vms', '', 1],
    ['Процессор', 'cpu', 'max_cpu', ' vCPU', 1],
    ['Память', 'ram', 'max_ram', ' ГБ', 1024],
    ['Хранилище', 'disk', 'max_disk', ' ГБ', 1],
];
$money = static fn ($value) => number_format((float) $value, 2, ',', ' ') . ' ₽';
$running = (int) $usage['running'];
$total = (int) $usage['guests'];
require_once __DIR__ . '/../includes/license_guard.php';
$orderBlock = homevladLicenseBlockReason($pdo, ['vms_created'=>1,'vcpu'=>1,'ram_mib'=>1]);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php require __DIR__ . '/../includes/app_head.php'; ?>
    <title>Инфраструктура | HomeVlad Cloud</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="/css/workspace.css?v=7">
    <link rel="stylesheet" href="/css/cloud-overview.css?v=4">
    <script src="https://cdn.jsdelivr.net/npm/chart.js" defer></script>
    <script src="/js/cloud-overview.js?v=1" defer></script>
</head>
<body class="workspace cloud-overview">
    <?php require __DIR__ . '/headers/workspace_nav.php'; ?>
    <div class="workspace-layout">
        <main class="cloud-main">
            <header class="cloud-welcome">
                <h1>Обзор</h1>
                <p>Баланс, расходы и ресурсы аккаунта</p>
            </header>
            <div class="cloud-columns">
                <section class="cloud-panel cloud-finances" aria-labelledby="cloud-billing">
                    <header class="cloud-section-head cloud-balance">
                        <div>
                            <h2 id="cloud-billing">Баланс</h2>
                            <strong><?= $money($user['balance']) ?></strong>
                        </div>
                        <a class="cloud-primary" href="/templates/billing.php#payment-form">Пополнить</a>
                    </header>
                    <dl class="cloud-money">
                        <div><dt>Бонусы</dt><dd><?= $money($user['bonus_balance']) ?></dd></div>
                        <div><dt>Последний платёж<?= $lastPayment ? ' · ' . date('d.m.Y', strtotime($lastPayment['created_at'])) : '' ?></dt><dd><?= $lastPayment ? $money($lastPayment['amount']) : '—' ?></dd></div>
                    </dl>
                </section>
                <section class="cloud-panel cloud-expenses" aria-labelledby="cloud-expenses-title">
                    <header class="cloud-section-head">
                        <div>
                            <h2 id="cloud-expenses-title">Расходы</h2>
                            <strong id="cloud-expense-total" aria-live="polite"><?= $money(array_sum(array_column(array_slice($expenseSeries, -30), 1))) ?></strong>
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

                <section class="cloud-panel cloud-inventory" aria-labelledby="cloud-servers">
                    <header class="cloud-section-head">
                        <div>
                            <h2 id="cloud-servers">Мои ВМ</h2>
                            <p><?= $total ?> всего · <?= $running ?> запущено</p>
                        </div>
                        <div class="cloud-inventory-actions">
                            <label class="cloud-search"><i class="fas fa-search" aria-hidden="true"></i><input type="search" id="cloud-guest-search" aria-label="Поиск по последним серверам" placeholder="Поиск по серверам…"></label>
                            <a class="cloud-primary" href="/templates/order_vm.php">Создать ВМ</a>
                        </div>
                    </header>
                    <?php if ($guests): ?>
                        <div class="cloud-table-wrap"><table class="cloud-guests">
                            <thead><tr><th scope="col">Название</th><th scope="col">Конфигурация</th><th scope="col">IP-адрес</th><th scope="col">Статус</th><th scope="col">Стоимость</th></tr></thead>
                            <tbody>
                            <?php foreach ($guests as $guest):
                                $type = $guest['vm_type'] === 'lxc' ? 'lxc' : 'qemu';
                                $status = match ($guest['status']) {
                                    'running' => 'Работает',
                                    'stopped' => 'Остановлен',
                                    'suspended' => 'Приостановлен',
                                    'creating' => 'Создаётся',
                                    default => 'Неизвестно',
                                };
                            ?>
                                <tr class="cloud-guest">
                                    <td><div class="cloud-guest-name">
                                        <span class="cloud-guest-icon" aria-hidden="true"><i class="fas <?= $type === 'lxc' ? 'fa-cube' : 'fa-server' ?>"></i></span>
                                        <div><a href="/templates/my_vms.php?guest=<?= (int) $guest['vm_id'] ?>&amp;type=<?= $type ?>"><?= htmlspecialchars($guest['hostname'] ?: 'Сервер') ?></a>
                                        <small><?= htmlspecialchars(guestInstallImageLabel($guest)) ?> · №<?= (int) $guest['vm_id'] ?></small></div>
                                    </div></td>
                                    <td><?= (int) $guest['cpu'] ?> vCPU · <?= (int) $guest['ram'] / 1024 ?> ГБ RAM · <?= (int) $guest['disk'] ?> ГБ</td>
                                    <td><?= htmlspecialchars($guest['ip_address'] ?: '—') ?></td>
                                    <td><span class="cloud-status"><span class="cloud-dot <?= $guest['status'] === 'running' ? 'is-running' : '' ?>"></span><?= $status ?></span></td>
                                    <td><?php if ($guest['current_price'] === null): ?>
                                        —
                                    <?php elseif ($guest['billing_period'] === 'hour'): ?>
                                        <?= rtrim(rtrim(number_format($guest['current_price'], 6, ',', ' '), '0'), ',') ?> ₽ / ч
                                    <?php else: ?>
                                        <?= $money($guest['current_price']) ?> / мес.
                                    <?php endif; ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr id="cloud-guest-empty" hidden><td colspan="5">Серверы не найдены.</td></tr>
                            </tbody>
                        </table></div>
                        <a class="cloud-all-guests" href="/templates/my_vms.php">Все серверы →</a>
                    <?php else: ?>
                        <div class="cloud-empty">
                            <i class="fas fa-server" aria-hidden="true"></i>
                            <p>На аккаунте пока нет серверов.</p>
                            <?= homevladLicenseAction('/templates/order_vm.php', '', 'Выбрать конфигурацию →', $orderBlock) ?>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="cloud-panel cloud-limits" aria-labelledby="cloud-resources">
                    <header class="cloud-section-head">
                        <div><h2 id="cloud-resources">Квоты</h2><p>Выделено серверам / лимит аккаунта</p></div>
                    </header>
                    <?php foreach ($resources as [$label, $usedKey, $limitKey, $unit, $divisor]):
                        $used = (int) $usage[$usedKey];
                        $limit = isset($quota[$limitKey]) ? (int) $quota[$limitKey] : null;
                        $percent = $limit > 0 ? round(100 * $used / $limit) : null;
                    ?>
                        <div class="cloud-limit">
                            <div><strong><?= $label ?></strong><span><?= $used / $divisor ?> / <?= $limit === null ? '—' : $limit / $divisor ?><?= $unit ?></span></div>
                            <?php if ($percent !== null): ?>
                                <progress class="<?= $percent >= 85 ? 'near-limit' : '' ?>" max="100" value="<?= min(100, $percent) ?>" aria-label="<?= $label ?>, выделено <?= $percent ?>%"></progress>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </section>

                <section class="cloud-panel cloud-links" aria-labelledby="cloud-help">
                    <header class="cloud-section-head"><h2 id="cloud-help">Быстрые действия</h2></header>
                    <a href="/templates/order_vm.php"><i class="fas fa-plus" aria-hidden="true"></i> Создать ВМ</a>
                    <a href="/templates/billing.php#payment-form"><i class="fas fa-wallet" aria-hidden="true"></i> Пополнить баланс</a>
                    <a href="/templates/monitoring.php" data-cabinet-dialog="Мониторинг"><i class="fas fa-chart-line" aria-hidden="true"></i> Мониторинг</a>
                    <a href="/templates/support.php"><i class="fas fa-headset" aria-hidden="true"></i> Поддержка</a>
                </section>
            </div>
        </main>
    </div>
    <?php
    $footer = __DIR__ . '/headers/user_footer.php';
    if (is_file($footer)) {
        require $footer;
    }
    ?>
</body>
</html>
