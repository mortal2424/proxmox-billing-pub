<?php
if (!isset($stats, $pdo)) { http_response_code(404); return; }
$operations = true;
$workspaceTitle = 'Дашборд';
$nodes = $pdo->query('SELECT id,node_name,is_active,status,last_check FROM proxmox_nodes ORDER BY node_name')->fetchAll(PDO::FETCH_ASSOC);
$nodeNames = array_column($nodes, 'node_name', 'id');
$pending = safeQuery($pdo, "SELECT COUNT(*) FROM payments WHERE status='pending'")->fetchColumn();
$items = [];
$events = [];
foreach ($nodes as $node) {
    if ((int) $node['is_active'] === 1 && $node['status'] === 'offline') {
        $items[] = [$node['node_name'] . ' недоступна', 'Последняя проверка ноды завершилась ошибкой.', $node['last_check'], 'danger', 'fa-triangle-exclamation', '/admin/nodes.php'];
    }
}
if ((int) $pending > 0) $items[] = ['Платежи на проверке', 'Ожидают подтверждения: ' . (int) $pending, null, 'warning', 'fa-clock', '/admin/payments.php'];
if ($stats['open_tickets'] > 0) $items[] = ['Открытые тикеты', 'Требуют ответа: ' . $stats['open_tickets'], null, 'warning', 'fa-ticket', '/admin/ticket.php'];
if ($stats['error_vms'] > 0) $items[] = ['Ошибки ВМ', 'Виртуальных машин с ошибками: ' . $stats['error_vms'], null, 'danger', 'fa-server', '/admin/vms.php?status=error'];
foreach ($recent_tickets as $ticket) $events[] = ['Создан тикет #' . $ticket['id'], $ticket['subject'], $ticket['created_at'], 'warning', 'fa-ticket', '/admin/ticket.php'];
foreach ($recent_vms as $vm) $events[] = ['Добавлен сервер', $vm['hostname'] . ' · VMID ' . $vm['vm_id'], $vm['created_at'], 'ok', 'fa-server', '/admin/proxmox.php'];
foreach ($recent_users as $user) $events[] = ['Создан пользователь', $user['email'], $user['created_at'], 'neutral', 'fa-user', '/admin/users.php'];
foreach ($items as $item) if ($item[2]) $events[] = $item;
usort($events, static fn ($a,$b) => strcmp((string) $b[2], (string) $a[2]));
require __DIR__ . '/workspace-head.php';
?>
<main class="aw-main">
    <h1>Дашборд</h1>
    <div class="aw-operations">
        <div class="aw-stack">
            <section class="aw-card aw-attention">
                <header class="aw-card-head"><h2>Требует внимания <span class="aw-count"><?= count($items) ?></span></h2><a href="/admin/logs.php">Все события →</a></header>
                <?php if (!$items): ?><p class="aw-empty">Нет открытых предупреждений.</p><?php endif ?>
                <div class="aw-alert-list">
                    <?php foreach ($items as [$title,$desc,$time,$tone,$icon,$url]): ?>
                    <a class="aw-alert" data-aw-searchable href="<?= $h($url) ?>">
                        <span class="aw-tile <?= $h($tone) ?>"><i class="fas <?= $h($icon) ?>" aria-hidden="true"></i></span>
                        <span><strong><?= $h($title) ?></strong><small><?= $h($desc) ?></small></span>
                        <time><?= $time ? $h(date('H:i', strtotime($time))) : '' ?></time>
                        <span class="aw-pill <?= $h($tone) ?>"><?= $tone === 'danger' ? 'Критично' : 'Внимание' ?></span><span aria-hidden="true">···</span>
                    </a>
                    <?php endforeach ?>
                </div>
            </section>
            <div class="aw-overview-metrics">
                <?php foreach ([
                    ['Гости',$stats['total_vms'],$stats['running_vms'].' запущено','fa-server','/admin/proxmox.php'],
                    ['Пользователи',$stats['total_users'],'','fa-users','/admin/users.php'],
                    ['Тикеты',$stats['open_tickets'],'открыто','fa-ticket','/admin/ticket.php'],
                    ['Поступления',number_format($stats['today_income'],0,',',' ').' ₽','сегодня','fa-coins','/admin/payments.php'],
                ] as [$label,$value,$caption,$icon,$url]): ?>
                    <a class="aw-card aw-stat" href="<?= $h($url) ?>"><span class="aw-tile"><i class="fas <?= $h($icon) ?>" aria-hidden="true"></i></span><span><small><?= $h($label) ?></small><strong><?= $h($value) ?></strong><?php if ($caption): ?><small><?= $h($caption) ?></small><?php endif ?></span></a>
                <?php endforeach ?>
            </div>
            <section class="aw-card">
                <header class="aw-card-head"><h2>Состояние инфраструктуры</h2><a href="/admin/nodes.php">Ноды →</a></header>
                <div class="aw-nodes">
                    <?php foreach ($nodes as $node):
                    $state = !(int) $node['is_active'] ? ['neutral','Отключена'] : match ($node['status']) {
                        'online' => ['ok','В сети'], 'offline' => ['danger','Недоступна'], default => ['warning','Нет данных'],
                    }; ?>
                        <a href="/admin/nodes.php" class="aw-node" data-aw-searchable<?= (int) $node['is_active'] && $state[0] !== 'danger' ? ' data-aw-node="' . (int) $node['id'] . '"' : '' ?>><span class="aw-tile <?= $state[0] ?>"><i class="fas fa-server" aria-hidden="true"></i></span><span><strong><?= $h($node['node_name']) ?></strong><small class="aw-state <?= $state[0] ?>">● <?= $state[1] ?></small></span><small class="aw-node-capacity"></small></a>
                    <?php endforeach ?>
                    <?php if (!$nodes): ?><p class="aw-empty">Ноды ещё не добавлены.</p><?php endif ?>
                </div>
            </section>
            <section class="aw-card aw-table-scroll" aria-label="Последние виртуальные машины">
                <table class="aw-table">
                    <thead><tr><th>Название</th><th>VMID</th><th>Нода</th><th>Владелец</th><th>Статус</th><th>Ресурсы</th><th aria-label="Действия"></th></tr></thead>
                    <tbody>
                    <?php foreach ($recent_vms as $vm): ?>
                        <tr data-aw-searchable><td><i class="fas fa-server aw-mini-icon" aria-hidden="true"></i> <strong><?= $h($vm['hostname']) ?></strong></td><td><?= (int) $vm['vm_id'] ?></td><td><?= $h($nodeNames[$vm['node_id']] ?? '—') ?></td><td><?= $h($vm['full_name'] ?: $vm['email']) ?></td>
                        <td><span class="aw-pill <?= $vm['status'] === 'running' ? 'ok' : ($vm['status'] === 'suspended' ? 'warning' : 'neutral') ?>"><?= $h(match ($vm['status']) {'running'=>'Запущена','stopped'=>'Остановлена','suspended'=>'Приостановлена','creating'=>'Создаётся','error'=>'Ошибка',default=>$vm['status']}) ?></span></td>
                        <td><?= (int) $vm['cpu'] ?> vCPU, <?= (int) $vm['ram'] / 1024 ?> ГиБ RAM</td><td><a href="/admin/proxmox.php?node=<?= (int) $vm['node_id'] ?>&amp;vmid=<?= (int) $vm['vm_id'] ?>" aria-label="Открыть ВМ">···</a></td></tr>
                    <?php endforeach ?>
                    <?php if (!$recent_vms): ?><tr><td colspan="7">Виртуальных машин пока нет.</td></tr><?php endif ?>
                    </tbody>
                </table>
            </section>
        </div>
        <aside class="aw-card aw-events">
            <header class="aw-card-head"><h2><span class="aw-state ok">●</span> Лента событий</h2></header>
            <ol>
            <?php foreach (array_slice($events,0,9) as [$title,$desc,$time,$tone,$icon,$url]): ?>
                <li data-aw-searchable><time><?= $time ? $h(date('H:i',strtotime($time))) : '—' ?></time><span class="aw-tile <?= $h($tone) ?>"><i class="fas <?= $h($icon) ?>" aria-hidden="true"></i></span><a href="<?= $h($url) ?>"><strong><?= $h($title) ?></strong><small><?= $h($desc) ?></small></a></li>
            <?php endforeach ?>
            </ol>
            <?php if (!$events): ?><p class="aw-empty">Событий пока нет.</p><?php endif ?>
            <a class="aw-events-more" href="/admin/logs.php">Вся лента →</a>
        </aside>
    </div>
</main>
</body></html>
