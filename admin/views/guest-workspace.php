<?php
if (!isset($nodes, $pdo)) { http_response_code(404); return; }
require_once __DIR__ . '/../../includes/guest_install_image.php';
$operations = false;
$workspaceTitle = 'Управление ВМ';
$registered = $pdo->query("SELECT v.*, u.email, u.full_name
    FROM vms v LEFT JOIN users u ON u.id=v.user_id WHERE v.status <> 'deleted'")->fetchAll(PDO::FETCH_ASSOC);
$metadata = [];
$inventoryNodes = [];
foreach ($nodes as $node) $inventoryNodes[(int) $node['id']] = $node['node_name'];
foreach ($registered as $vm) {
    $type = $vm['vm_type'] === 'lxc' ? 'lxc' : 'qemu';
    $key = $vm['node_id'] . ':' . $type . ':' . $vm['vm_id'];
    $metadata[$key] = [
        'nodeId'=>(int) $vm['node_id'], 'node'=>$inventoryNodes[$vm['node_id']] ?? '—',
        'vmid'=>(int) $vm['vm_id'], 'type'=>$type, 'name'=>$vm['hostname'], 'status'=>$vm['status'],
        'owner'=>$vm['full_name'] ?: ($vm['email'] ?? ''), 'email'=>$vm['email'] ?? '',
        'image'=>guestInstallImageLabel($vm), 'ip'=>$vm['ip_address'] ?? '', 'created'=>$vm['created_at'],
        'network'=>$vm['network'] ?? '', 'storage'=>$vm['storage'] ?? '',
        'cpus'=>(int) $vm['cpu'], 'ram'=>(int) $vm['ram'] * 1048576, 'disk'=>(int) $vm['disk'] * 1073741824,
    ];
}
$counts = [
    'users'=>(int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'tickets'=>(int) $pdo->query("SELECT COUNT(*) FROM tickets WHERE status IN ('open','pending')")->fetchColumn(),
];
require __DIR__ . '/workspace-head.php';
?>
<main class="aw-main">
    <div class="aw-guest-grid">
        <div class="aw-stack">
            <div class="aw-titlebar"><h1>Управление ВМ</h1><div class="aw-actions">
                <a class="aw-primary" href="/admin/vm_add.php"><i class="fas fa-plus" aria-hidden="true"></i> Создать ВМ</a>
                <details class="aw-actions-menu"><summary>··· Действия</summary><div><button type="button" id="aw-refresh">Обновить данные</button><a href="/admin/proxmox.php?view=nodes">Посмотреть по нодам</a><a href="/admin/vms.php">Административные ВМ</a></div></details>
                <a class="aw-button" href="/admin/image.php"><i class="fas fa-arrow-up-from-bracket" aria-hidden="true"></i> Образы ОС</a>
                <button type="button" id="aw-export"><i class="fas fa-download" aria-hidden="true"></i> Экспорт</button>
            </div></div>
            <div class="aw-card aw-guest-metrics<?= panelInterfacePreference('admin') === 'new' ? ' ui-dashboard-band' : '' ?>">
                <?php foreach ([['ВМ и LXC','—','fa-server','/admin/proxmox.php'],['Пользователи',$counts['users'],'fa-users','/admin/users.php'],['Тикеты',$counts['tickets'],'fa-ticket','/admin/ticket.php'],['Ноды',count($nodes),'fa-layer-group','/admin/nodes.php']] as $index=>[$label,$value,$icon,$url]): ?>
                    <a class="aw-stat" href="<?= $h($url) ?>"><span class="aw-tile"><i class="fas <?= $h($icon) ?>" aria-hidden="true"></i></span><span><small><?= $h($label) ?></small><strong<?= $index === 0 ? ' id="aw-total"' : '' ?>><?= $h($value) ?></strong><?php if ($index === 0): ?><small id="aw-running"></small><?php endif ?></span></a>
                <?php endforeach ?>
            </div>
            <section class="aw-card aw-guest-table">
                <div class="aw-filters">
                    <select id="aw-owner" aria-label="Владелец"><option value="">Все владельцы</option></select>
                    <select id="aw-status" aria-label="Статус"><option value="">Все статусы</option><option value="running">Запущена</option><option value="stopped">Остановлена</option><option value="suspended">Приостановлена</option><option value="error">Ошибка</option><option value="unknown">Нет данных</option></select>
                    <select id="aw-node" aria-label="Нода"><option value="">Все ноды</option><?php foreach ($nodes as $node): ?><option value="<?= (int) $node['id'] ?>"><?= $h($node['node_name']) ?></option><?php endforeach ?></select>
                    <input id="aw-table-search" type="search" placeholder="По названию, VMID, IP…" aria-label="Поиск в таблице">
                    <span id="aw-filtered"></span>
                </div>
                <p id="aw-inventory-status" class="aw-empty" role="status"></p>
                <div class="aw-table-scroll"><table class="aw-table">
                    <thead><tr><th>Название</th><th>VMID</th><th>Нода</th><th>Владелец</th><th>Статус</th><th>Ресурсы</th><th aria-label="Действия"></th></tr></thead>
                    <tbody id="aw-guest-rows"></tbody>
                </table></div>
                <div id="aw-guest-empty" role="status" hidden>ВМ и контейнеры не найдены.</div>
                <div class="aw-pagination">
                    <span id="aw-page-summary"></span>
                    <label><select id="aw-page-size" aria-label="ВМ на странице"><option value="10">10 на странице</option><option value="25">25 на странице</option><option value="50">50 на странице</option></select></label>
                    <button type="button" id="aw-prev" aria-label="Предыдущая страница">‹</button><span id="aw-page-number"></span><button type="button" id="aw-next" aria-label="Следующая страница">›</button>
                </div>
            </section>
        </div>
        <aside id="aw-detail" class="aw-card aw-detail" aria-label="Выбранная ВМ" hidden>
            <header class="aw-detail-head"><span class="aw-tile"><i class="fas fa-server" aria-hidden="true"></i></span><span><h2 id="aw-detail-name"></h2><small id="aw-detail-id"></small></span><button type="button" id="aw-close" aria-label="Закрыть карточку">×</button></header>
            <div class="aw-detail-actions"><span id="aw-detail-status"></span><a class="aw-button" id="aw-console" target="_blank" rel="noopener"><i class="fas fa-terminal" aria-hidden="true"></i> Консоль</a><button id="aw-metrics" type="button">Метрики</button></div>
            <div class="aw-detail-tabs" aria-label="Сведения о ВМ">
                <button type="button" data-aw-tab="general" aria-pressed="true">Общие</button><button type="button" data-aw-tab="resources" aria-pressed="false">Ресурсы</button><button type="button" data-aw-tab="network" aria-pressed="false">Сеть</button><button type="button" data-aw-tab="disk" aria-pressed="false">Диски</button>
            </div>
            <dl id="aw-detail-fields"></dl>
            <div id="aw-detail-usage"></div>
            <section id="aw-metric-history" hidden aria-label="История метрик">
                <h3>Нагрузка за последний час</h3>
                <p id="aw-history-status" role="status"></p>
                <canvas width="330" height="110" aria-label="График CPU и RAM" id="aw-history-chart"></canvas>
                <small>Бирюзовый — CPU, синий — RAM</small>
            </section>
            <div class="aw-power" id="aw-power"></div><p id="aw-action-status" role="status"></p>
        </aside>
    </div>
</main>
<script id="aw-inventory" type="application/json"><?= json_encode(['nodes'=>$inventoryNodes,'meta'=>(object) $metadata,'csrf'=>formCsrfToken()], JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) ?></script>
<script src="/admin/js/guest-workspace.js?v=3" defer></script>
</body></html>
