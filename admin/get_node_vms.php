<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/proxmox_functions.php';

header('Content-Type: application/json');

if (!isAdmin()) {
    http_response_code(403);
    echo json_encode(['error' => 'Доступ запрещен']);
    exit;
}

$nodeId = $_GET['node_id'] ?? null;
if (!$nodeId || !is_numeric($nodeId)) {
    http_response_code(400);
    echo json_encode(['error' => 'Неверный ID ноды']);
    exit;
}

$db = new Database();
$pdo = $db->getConnection();

try {
    $stmt = $pdo->prepare("
        SELECT n.*, c.name as cluster_name
        FROM proxmox_nodes n
        JOIN proxmox_clusters c ON c.id = n.cluster_id
        WHERE n.id = ? AND n.is_active = 1
    ");
    $stmt->execute([$nodeId]);
    $node = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$node) {
        http_response_code(404);
        echo json_encode(['error' => 'Нода не найдена или неактивна']);
        exit;
    }

    // Передаем все необходимые параметры, включая nodeId и pdo
    $proxmox = new ProxmoxAPI(
        $node['hostname'],
        $node['username'],
        $node['password'],
        $node['ssh_port'] ?? 22,
        $node['node_name'],
        $nodeId, // Добавляем ID ноды
        $pdo     // Добавляем подключение к БД
    );

    if (($_GET['view'] ?? '') === 'resources') {
        session_write_close();
        $status = $proxmox->request('GET', '/nodes/' . rawurlencode($node['node_name']) . '/status');
        $threads = (int)($status['cpuinfo']['cpus'] ?? 0);
        $memoryTotal = (int)($status['memory']['total'] ?? 0);
        $memoryUsed = $status['memory']['used'] ?? null;
        $cpu = $status['cpu'] ?? null;
        if ($threads < 1 || $memoryTotal < 1 || !is_numeric($cpu) || !is_numeric($memoryUsed)) {
            throw new RuntimeException('Неполные данные о ресурсах ноды');
        }
        echo json_encode([
            'threads' => $threads,
            'cpu' => max(0, min(1, (float)$cpu)),
            'memoryTotal' => $memoryTotal,
            'memoryUsed' => max(0, min($memoryTotal, (int)$memoryUsed)),
        ]);
        exit;
    }

    if (($_GET['view'] ?? '') === 'guest-metrics') {
        $vmid = filter_var($_GET['vmid'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        $type = $_GET['type'] ?? '';
        if (!$vmid || !in_array($type, ['qemu', 'lxc'], true)) {
            http_response_code(400);
            echo json_encode(['error'=>'Укажите ВМ или контейнер']);
            exit;
        }
        session_write_close();
        $points = $proxmox->request('GET', '/nodes/' . rawurlencode($node['node_name']) . '/' . $type . '/' . $vmid . '/rrddata', ['timeframe'=>'hour']);
        echo json_encode(['points'=>array_map(static fn ($point) => [
            'time'=>(int) ($point['time'] ?? 0),
            'cpu'=>isset($point['cpu']) ? (float) $point['cpu'] * 100 : null,
            'ram'=>isset($point['mem']) && !empty($point['maxmem']) ? 100 * (float) $point['mem'] / (float) $point['maxmem'] : null,
        ], $points)], JSON_THROW_ON_ERROR);
        exit;
    }

    if (($_GET['view'] ?? '') === 'inventory') {
        session_write_close();
        $guests = [];
        foreach (['qemu', 'lxc'] as $type) {
            foreach ($proxmox->request('GET', '/nodes/' . rawurlencode($node['node_name']) . '/' . $type) as $guest) {
                $guests[] = [
                    'vmid'=>(int) $guest['vmid'], 'name'=>$guest['name'] ?? $type, 'type'=>$type,
                    'status'=>$guest['status'] ?? 'unknown', 'cpus'=>(int) ($guest['cpus'] ?? 0),
                    'ram'=>(int) ($guest['maxmem'] ?? 0), 'memoryUsed'=>(int) ($guest['mem'] ?? 0),
                    'disk'=>(int) ($guest['maxdisk'] ?? 0), 'cpu'=>(float) ($guest['cpu'] ?? 0),
                    'uptime'=>(int) ($guest['uptime'] ?? 0),
                ];
            }
        }
        echo json_encode(['vms'=>$guests], JSON_THROW_ON_ERROR);
        exit;
    }

    $vms = $proxmox->getVirtualMachines();
    foreach ($proxmox->request('GET', '/nodes/' . rawurlencode($node['node_name']) . '/lxc') as $guest) {
        $vms[] = [
            'vmid' => (int)$guest['vmid'],
            'name' => $guest['name'] ?? 'LXC',
            'status' => $guest['status'] ?? 'unknown',
            'type' => 'lxc',
            'cpus' => (int)($guest['cpus'] ?? 0),
            'mem' => round(($guest['mem'] ?? 0) / 1073741824, 2),
            'disk' => round(($guest['maxdisk'] ?? 0) / 1073741824, 2),
        ];
    }
    echo json_encode(['vms' => $vms]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'error' => 'Ошибка получения данных',
        'details' => $e->getMessage()
    ]);
    error_log("Proxmox VM Error: " . $e->getMessage());
}
