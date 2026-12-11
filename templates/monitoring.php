<?php
session_start();
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/headers/workspace_preference.php';
checkAuth();
$pdo = (new Database())->getConnection();
$query = $pdo->prepare('SELECT * FROM users WHERE id = ?');
$query->execute([$_SESSION['user']['id']]);
$user = $query->fetch(PDO::FETCH_ASSOC);
$guestQuery = $pdo->prepare("SELECT id, hostname, vm_type, status, cpu, ram, disk, ip_address, os_version
    FROM vms WHERE user_id = ? AND status IN ('running', 'stopped', 'suspended')
    ORDER BY hostname, id");
$guestQuery->execute([(int) $_SESSION['user']['id']]);
$monitoredGuests = $guestQuery->fetchAll(PDO::FETCH_ASSOC);
$embedded = ($_GET['embed'] ?? '') === '1';
if ($embedded) {
    header('X-Frame-Options: SAMEORIGIN');
    header("Content-Security-Policy: frame-ancestors 'self'");
}
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta http-equiv="refresh" content="300">
<title>Мониторинг | HomeVlad Cloud</title>
<?php require __DIR__ . '/../includes/app_head.php'; ?>
<link rel="stylesheet" href="/css/user-palette.css">
<link rel="stylesheet" href="/css/themes.css">
<link rel="stylesheet" href="/css/cabinet-monitoring.css?v=3">
<link rel="stylesheet" href="/css/service-overview.css?v=<?= (int)filemtime(__DIR__ . '/../css/service-overview.css') ?>">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<?php if ($workspaceLite): ?><link rel="stylesheet" href="/css/workspace.css?v=14">
    <link rel="stylesheet" href="/css/workspace-navigation.css?v=1"><?php endif; ?>
<style>
body { margin: 0; font-family: system-ui, sans-serif; background: #f1f6f8; }

.customer-monitoring { margin-left: 280px; padding: 24px; }
.cabinet-embedded .customer-monitoring { margin: 0; padding: .8rem; }
.workspace-layout .customer-monitoring { margin: 0; padding: 0; min-width: 0; }
@media(max-width:992px) { .customer-monitoring { margin-left: 0; padding: 16px; } }
</style>
</head>
<body<?= $embedded ? ' class="cabinet-embedded workspace"' : ($workspaceLite ? ' class="workspace"' : '') ?>>
<?php if ($embedded): ?>
<script>document.body.classList.toggle('dark-theme', (localStorage.getItem('homevlad-theme-choice') ?? localStorage.getItem('theme')) === 'dark');</script>
<?php endif; ?>
<?php if (!$embedded): ?>
<?php if ($workspaceLite): ?>
<?php require __DIR__ . '/headers/workspace_nav.php'; ?>
<div class="workspace-layout">
    <?php require __DIR__ . '/headers/workspace_sidebar.php'; ?>
<?php else: ?>
<?php require __DIR__ . '/headers/user_header.php'; ?>
<?php require __DIR__ . '/headers/user_sidebar.php'; ?>
<?php endif; ?>
<?php endif; ?>
<main class="customer-monitoring">
    <header class="monitor-heading monitor-page-heading"><div><h1>Мониторинг</h1><p>Нагрузка и состояние виртуальных машин и контейнеров.</p></div><?php if (!$workspaceLite): ?><a href="/status/"<?= $embedded ? ' target="_top"' : '' ?>>Статус платформы</a><?php endif ?></header>
    <div class="monitor-layout">
        <section class="monitor-card">
            <header class="monitor-heading">
                <h2><?= $workspaceLite ? 'Мои ресурсы' : 'Мои ВМ' ?> <small><?= count($monitoredGuests) ?></small></h2>
                <input type="search" id="monitor-search" placeholder="Поиск по имени или IP" aria-label="Поиск по имени или IP">
            </header>
            <div class="monitor-table">
                <table>
                    <thead><tr><th scope="col">Название</th><th scope="col">Конфигурация</th><th scope="col">IP-адрес</th><th scope="col">Статус</th><th scope="col">CPU</th><th scope="col">RAM</th></tr></thead>
                    <tbody>
                        <?php foreach ($monitoredGuests as $guest):
                            $state = ['running'=>'Запущен', 'stopped'=>'Остановлен', 'suspended'=>'Приостановлен'][$guest['status']];
                        ?>
                        <tr data-monitor-guest="<?= (int) $guest['id'] ?>" data-kind="<?= $guest['vm_type'] === 'lxc' ? 'lxc' : 'qemu' ?>">
                            <td><button type="button" class="monitor-guest-button"><i class="fas fa-server" aria-hidden="true"></i> <?= htmlspecialchars($guest['hostname'] ?: 'Сервер') ?></button><small><?= htmlspecialchars(trim((string) $guest['os_version']) ?: strtoupper($guest['vm_type'])) ?></small></td>
                            <td><?= (int) $guest['cpu'] ?> vCPU · <?= (int) $guest['ram'] / 1024 ?> ГиБ · <?= (int) $guest['disk'] ?> ГиБ</td>
                            <td><?= htmlspecialchars($guest['ip_address'] ?: '—') ?></td>
                            <td><span class="monitor-state" data-state="<?= $guest['status'] ?>"><?= $state ?></span></td>
                            <td data-metric="cpu"><span>—</span><progress max="100" hidden aria-label="Загрузка CPU"></progress></td>
                            <td data-metric="ram"><span>—</span><progress max="100" hidden aria-label="Загрузка RAM"></progress></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p id="monitor-empty"<?= $monitoredGuests ? ' hidden' : '' ?>>Серверы не найдены.</p>
            <div class="monitor-pagination"><button type="button" id="monitor-prev" aria-label="Предыдущая страница">←</button><span id="monitor-page"></span><button type="button" id="monitor-next" aria-label="Следующая страница">→</button></div>
        </section>
        <aside class="monitor-card monitor-detail" id="monitor-detail" hidden>
            <header class="monitor-heading"><h2 id="monitor-title">Мониторинг ВМ</h2><button type="button" id="monitor-close" aria-label="Закрыть">×</button></header>
            <label>Период <select id="monitor-period"><option value="hour">1 час</option><option value="day" selected>24 часа</option><option value="week">7 дней</option><option value="month">30 дней</option></select></label>
            <div class="monitor-live">
                <div><span>CPU</span><strong id="monitor-live-cpu">—</strong></div>
                <div><span>RAM</span><strong id="monitor-live-ram">—</strong></div>
            </div>
            <p id="monitor-message" role="status"></p>
            <div id="monitor-charts" hidden>
                <section><h3>Нагрузка CPU</h3><div class="monitor-chart"><canvas id="monitor-cpu" aria-label="Нагрузка CPU" role="img"></canvas></div></section>
                <section><h3>Нагрузка RAM</h3><div class="monitor-chart"><canvas id="monitor-ram" aria-label="Нагрузка RAM" role="img"></canvas></div></section>
                <?php if ($workspaceLite): ?>
                <section><h3>Диски · чтение и запись</h3><div class="monitor-chart"><canvas id="monitor-disk" aria-label="Скорость чтения и записи дисков" role="img"></canvas></div></section>
                <section><h3>Сеть · входящий и исходящий трафик</h3><div class="monitor-chart"><canvas id="monitor-network" aria-label="Скорость сети" role="img"></canvas></div></section>
                <?php endif; ?>
            </div>
        </aside>
    </div>
    <details class="monitor-card monitor-infra">
        <summary>Состояние инфраструктуры</summary>
        <div class="hv-overview"><div class="hv-status-stream">
        <?php $infrastructureOverview = true; require __DIR__ . '/../includes/infrastructure_status.php'; ?>
        </div></div>
    </details>
</main>
<script src="https://cdn.jsdelivr.net/npm/chart.js" defer></script>
<script src="/js/cabinet-monitoring.js?v=3" defer></script>
<script src="/js/service-overview.js?v=<?= (int)filemtime(__DIR__ . '/../js/service-overview.js') ?>" defer></script>
<?php if ($workspaceLite && !$embedded): ?></div><?php endif; ?>
</body>
</html>
