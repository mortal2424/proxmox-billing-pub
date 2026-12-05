<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/node_admin_guard.php';
require_once __DIR__ . '/admin_functions.php';
require_once __DIR__ . '/../includes/zone_placement.php';

$pdo = (new Database())->getConnection();
requireNodeAdministrator($pdo);
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$query = $pdo->prepare('SELECT * FROM proxmox_nodes WHERE id=?');
$query->execute([$id]);
$node = $query->fetch();
if (!$node) { http_response_code(404); exit('Нода не найдена'); }
$escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$error = '';
$inventoryErrors = [];
$submitted = null;
$notice = $_SESSION['placement_pool_notice'][$id] ?? '';
unset($_SESSION['placement_pool_notice'][$id]);
$inventory = ['network'=>[], 'storage'=>[]];
$api = null;
$path = '/nodes/' . rawurlencode($node['node_name']);
$interfaces = null;
try {
    $api = placementClient($node, $pdo);
    $interfaces = $api->request('GET', $path . '/network', ['type'=>'any_bridge']);
    if (!is_array($interfaces)) throw new RuntimeException('Некорректный список сетей');
    foreach ($interfaces as $entry) {
        if (in_array($entry['type'] ?? '', ['bridge','OVSBridge'], true)) $inventory['network'][] = $entry['iface'];
    }
} catch (Throwable $error) {
    $inventoryErrors[] = 'Сетевые мосты: ' . $error->getMessage();
    if ($api === null || $error instanceof ProxmoxConnectionException) {
        $api = null;
        $inventoryErrors[] = 'Хранилища и SDN недоступны без соединения с API.';
    }
}
if ($api !== null && is_array($interfaces)) {
    try {
        foreach (appliedPlacementSdn($api, $interfaces, true) as $entry) {
            if (strlen($entry['name']) <= 64) $inventory['network'][] = $entry['name'];
        }
    } catch (Throwable $error) {
        $inventoryErrors[] = 'SDN: ' . $error->getMessage();
    }
}
if ($api !== null) {
    try {
        $stores = $api->request('GET', $path . '/storage');
        if (!is_array($stores)) throw new RuntimeException('Некорректный список хранилищ');
        foreach ($stores as $entry) {
            if (array_intersect(['images','rootdir'], explode(',', $entry['content'] ?? ''))) {
                $inventory['storage'][] = $entry['storage'];
            }
        }
    } catch (Throwable $error) {
        $inventoryErrors[] = 'Хранилища: ' . $error->getMessage();
    }
}

// A slow Proxmox response can outlive the database session used to load the node.
$pdo = (new Database())->getConnection();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $kind = $_POST['kind'] ?? '';
        $pool = $_POST['pool'] ?? '';
        $action = $_POST['action'] ?? '';
        $displayName = $_POST['display_name'] ?? '';
        $members = $_POST['members'] ?? [];
        if (!is_string($kind) || !isset($inventory[$kind]) || !is_string($pool) ||
            !is_string($displayName) || !in_array($action, ['create', 'edit', 'delete'], true) ||
            !is_array($members) || array_filter($members, static fn($value) => !is_string($value))) {
            throw new InvalidArgumentException('Некорректные данные пула');
        }
        $pool = trim($pool);
        $displayName = trim($displayName);
        $submitted = compact('kind', 'pool', 'action', 'displayName', 'members');
        if (!preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $pool)) {
            throw new InvalidArgumentException('Код пула должен содержать от 1 до 64 букв латиницы, цифр, точек, дефисов или подчёркиваний');
        }
        if ($action !== 'delete' && (mb_strlen($displayName, 'UTF-8') > 100 || preg_match('/[[:cntrl:]]/u', $displayName))) {
            throw new InvalidArgumentException('Название должно содержать до 100 символов без управляющих знаков');
        }

        $pdo->beginTransaction();
        $pdo->prepare('SELECT id FROM proxmox_nodes WHERE id=? FOR UPDATE')->execute([$id]);
        $current = $pdo->prepare('SELECT resource FROM node_placement_pools WHERE node_id=? AND kind=? AND pool_name=? FOR UPDATE');
        $current->execute([$id, $kind, $pool]);
        $savedMembers = $current->fetchAll(PDO::FETCH_COLUMN);
        if ($action === 'create' && $savedMembers) {
            throw new InvalidArgumentException('Пул с таким кодом уже существует на этой ноде');
        }
        if ($action !== 'create' && !$savedMembers) {
            throw new InvalidArgumentException('Пул уже удалён. Обновите страницу');
        }
        if ($action !== 'delete' && (!$members || array_diff($members, array_merge($inventory[$kind], $savedMembers)))) {
            throw new InvalidArgumentException('Выберите хотя бы один ресурс из списка');
        }
        if ($action !== 'create') {
            $pdo->prepare('DELETE FROM node_placement_pools WHERE node_id=? AND kind=? AND pool_name=?')->execute([$id, $kind, $pool]);
        }
        if ($action !== 'delete') {
            $insert = $pdo->prepare('INSERT INTO node_placement_pools(node_id,kind,pool_name,resource,display_name) VALUES(?,?,?,?,?)');
            foreach (array_unique($members) as $member) {
                $insert->execute([$id, $kind, $pool, $member, $displayName === '' ? null : $displayName]);
            }
        }
        $pdo->commit();
        $_SESSION['placement_pool_notice'][$id] = match ($action) {
            'create' => 'Пул создан.',
            'edit' => 'Пул сохранён.',
            'delete' => 'Пул удалён.',
        };
        header('Location: node_placement_pools.php?id=' . $id, true, 303);
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $e instanceof InvalidArgumentException ? $e->getMessage() : 'Не удалось сохранить пул';
    }
}
$query = $pdo->prepare('SELECT kind,pool_name,resource,display_name FROM node_placement_pools WHERE node_id=? ORDER BY kind,pool_name,resource');
$query->execute([$id]);
$pools = ['network'=>[], 'storage'=>[]];
$labels = [];
foreach ($query->fetchAll() as $entry) {
    $pools[$entry['kind']][$entry['pool_name']][] = $entry['resource'];
    $labels[$entry['kind']][$entry['pool_name']] = $entry['display_name'];
}
$title = 'Пулы размещения | HomeVlad Cloud';
require __DIR__ . '/admin_header.php';
?>
<?php require __DIR__ . '/admin_sidebar.php'; ?>
<main class="aw-main aw-service-page">
<header class="aw-titlebar"><h1>Пулы размещения · <?= $escape($node['node_name']) ?></h1>
<a class="aw-button" href="nodes.php">К списку нод</a></header>
<p>Одинаковые коды пулов объединяют ресурсы нескольких нод в одной зоне.</p>
<?php if ($inventoryErrors): ?>
<div class="aw-service-notice" role="status">
<strong>Инвентарь ноды загружен не полностью</strong>
<ul><?php foreach ($inventoryErrors as $message): ?><li><?= $escape($message) ?></li><?php endforeach ?></ul>
<p>Сохранённые пулы доступны для редактирования.</p>
</div>
<?php endif ?>
<?php if ($notice !== ''): ?><p class="aw-service-notice" role="status"><?= $escape($notice) ?></p><?php endif ?>
<?php if ($error !== ''): ?><p class="aw-service-notice" role="alert"><?= $escape($error) ?></p><?php endif ?>
<div class="aw-pool-grid">
<?php foreach (['network' => 'Внешние сети', 'storage' => 'Хранилища'] as $kind => $label): ?>
<section class="aw-card">
<header class="aw-card-head"><h2><?= $escape($label) ?></h2></header>
<?php if ($kind === 'storage'): ?>
<p class="aw-service-inset aw-service-hint">Для пула отметьте несколько хранилищ одного класса. Панель выбирает подходящее хранилище по запасу свободного места после выделения диска. Все диски нового гостя создаются на выбранной ноде.</p>
<?php endif; ?>
<?php if (!$pools[$kind]): ?><p class="aw-empty">Пулов пока нет.</p><?php endif ?>
<div class="pool-list">
<?php foreach ($pools[$kind] + ['' => []] as $name => $saved): ?>
<?php
    $name = (string)$name;
    $creating = $name === '';
    $editing = $submitted && $submitted['kind'] === $kind && (
        $creating ? $submitted['action'] === 'create' : $submitted['action'] === 'edit' && $submitted['pool'] === $name
    );
    $selected = $editing ? $submitted['members'] : $saved;
    $options = array_unique(array_merge($inventory[$kind], $saved));
?>
<details class="pool-entry<?= $creating ? ' pool-entry-create' : '' ?>" <?= $editing ? 'open' : '' ?>>
<summary>
<?php if ($creating): ?>
    Создать пул
<?php else: ?>
    <strong><?= $escape($labels[$kind][$name] ?: $name) ?></strong>
    <?php if (!empty($labels[$kind][$name])): ?><small><?= $escape($name) ?></small><?php endif ?>
    <small><?= count($saved) ?> · <?= $escape(implode(', ', $saved)) ?></small>
    <span class="pool-entry-action">Редактировать</span>
<?php endif ?>
</summary>
<form method="post" class="pool-card aw-service-form">
<input type="hidden" name="node_csrf" value="<?= $escape($_SESSION['node_csrf']) ?>">
<input type="hidden" name="kind" value="<?= $escape($kind) ?>">
<label>Код пула
<input name="pool" required maxlength="64" pattern="[A-Za-z0-9_.\-]+" value="<?= $escape($editing && $creating ? $submitted['pool'] : $name) ?>" <?= $creating ? '' : 'readonly' ?>>
</label>
<label>Название для пользователей
<input name="display_name" maxlength="100" value="<?= $escape($editing ? $submitted['displayName'] : ($labels[$kind][$name] ?? '')) ?>" placeholder="<?= $kind === 'storage' ? 'Например, Быстрый NVMe SSD' : 'Например, Внешняя сеть' ?>">
</label>
<fieldset><legend>Ресурсы</legend>
<?php if (!$options): ?><span>Нет доступных ресурсов.</span><?php endif ?>
<?php foreach ($options as $resource): ?>
<label><input type="checkbox" name="members[]" value="<?= $escape($resource) ?>" <?= in_array($resource, $selected, true) ? 'checked' : '' ?>>
<?= $escape(str_contains($resource, '/') ? 'SDN · ' . $resource : $resource) ?>
<?php if (!in_array($resource, $inventory[$kind], true)): ?><small>вне инвентаря</small><?php endif ?>
</label>
<?php endforeach ?>
</fieldset>
<div class="pool-actions aw-actions">
<button class="aw-primary" name="action" value="<?= $creating ? 'create' : 'edit' ?>" <?= !$options ? 'disabled' : '' ?>><?= $creating ? 'Создать пул' : 'Сохранить' ?></button>
<?php if (!$creating): ?>
<button class="aw-danger-button" name="action" value="delete" formnovalidate onclick="return confirm('Удалить этот пул с текущей ноды?')">Удалить пул</button>
<?php endif ?>
</div>
</form>
</details>
<?php endforeach ?>
</div>
</section>
<?php endforeach ?>
</div></main>
<?php require __DIR__ . '/admin_footer.php'; ?>
