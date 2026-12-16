<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/proxmox_functions.php';
require_once __DIR__ . '/../includes/guest_ip.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

checkAuth();

$db = new Database();
$pdo = $db->getConnection();
$user_id = projectBind($pdo,$_SERVER['REQUEST_METHOD']==='POST');
$pid=projectId();
$account=$pdo->prepare('SELECT is_active FROM users WHERE id=?');$account->execute([$user_id]);
if(!$account->fetchColumn()){http_response_code(403);exit(json_encode(['error'=>'Доступ запрещён']));}

$action = $_GET['action'] ?? '';
$vm_id = $_GET['id'] ?? 0;

// Получаем базовые данные о VM
$stmt = $pdo->prepare("
    SELECT v.*, n.hostname AS node_hostname, n.username, n.password, n.node_name, n.id as node_id
    FROM vms v
    JOIN proxmox_nodes n ON v.node_id = n.id
    WHERE v.project_id=$pid AND v.id = ? AND v.user_id = ? AND v.status<>'deleted' AND n.is_active=1
");
$stmt->execute([$vm_id, $user_id]);
$vm = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$vm) {
    http_response_code(404);
    echo json_encode(['error' => 'VM not found']);
    exit;
}

// Инициализация Proxmox API
try {
    $proxmox = new ProxmoxAPI(
        $vm['node_hostname'],
        $vm['username'],
        $vm['password'],
        $vm['ssh_port'] ?? 22,
        $vm['node_name'],
        $vm['node_id'],
        $pdo
    );
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Proxmox connection error']);
    exit;
}

try {
switch ($action) {
    case 'get_ip':
        try {
            $live = readGuestIpAddresses([$proxmox, 'request'], $vm['node_name'], (int)$vm['vm_id'], $vm['vm_type']);
        } catch (Throwable $error) {
            $live = null;
        }
        echo json_encode(['addresses' => $live ?? $vm['ip_address'], 'live' => $live !== null]);
        break;

    case 'get_disks':
        if ($vm['vm_type'] === 'qemu') {
            // Для KVM получаем информацию о дисках
            try {
                // Disk actions and labels must use the same configuration snapshot.

                $choices = $proxmox->guestDiskChoices((int)$vm['vm_id']);
                $disks=$choices['disks'];
                unset($choices['disks']);
                $storages = [];
                foreach ($choices['stores'] as $name=>$available) $storages[]=['name'=>$name,'available'=>$available];

                $result = [
                    'createDisk' => $choices,
                    'disks' => array_map(function($disk) use ($storages) {
                        return [
                            'id' => $disk['id'],
                            'extra' => $disk['extra'],
                            'size' => $disk['size'],
                            'storage' => $disk['storage'],
                            'storages' => array_map(function($storage) use ($disk) {
                                return [
                                    'name' => $storage['name'],
                                    'available' => $storage['available'],
                                    'selected' => $storage['name'] === $disk['storage']
                                ];
                            }, array_values(array_filter($storages,fn($storage)=>$storage['name']===$disk['storage'])))
                        ];
                    }, $disks)
                ];
            } catch (Exception $e) {
                $result = ['disks' => [], 'error' => $e->getMessage()];
            }
        } else {
            // Для LXC просто возвращаем текущий размер диска
            $result = [
                'disk_size' => $proxmox->getVmDetailedInfo($vm['vm_id'],'lxc')['config']['disks'][0]['size'] ?? $vm['disk']
            ];
        }

        echo json_encode($result);
        break;

    case 'get_networks':
        try {
            if ($vm['vm_type'] === 'qemu') {
                // Для KVM
                $vm_info = $proxmox->getVmDetailedInfo($vm['vm_id'], $vm['vm_type']);
                $networks = $vm_info['config']['networks'] ?? [];
            } else {
                // Для LXC
                $config = $proxmox->getLxcConfig($vm['vm_id']);
                $networks = [];

                foreach ($config as $key => $value) {
                    if (strpos($key, 'net') === 0) {
                        $parts = explode(',', $value);
                        $net = ['id' => str_replace('net', '', $key)];

                        foreach ($parts as $part) {
                            if (strpos($part, '=') !== false) {
                                list($k, $v) = explode('=', $part);
                                if ($k === 'name') $net['name'] = $v;
                                if ($k === 'bridge') $net['bridge'] = $v;
                                if ($k === 'hwaddr') $net['mac'] = $v;
                            }
                        }

                        $networks[] = $net;
                    }
                }
            }

            $pools = $proxmox->guestNetworkPoolOptions();
            $available_networks = [];
            foreach ($pools as $pool => $bridge) {
                $available_networks[] = ['name' => (string)$pool, 'alias' => $bridge];
            }

            $result = [
                'networks' => array_map(function($net) {
                    return [
                        'id' => $net['id'],
                        'name' => $net['name'] ?? null,
                        'mac' => $net['mac'] ?? null,
                        'bridge' => $net['bridge'],
                        'alias' => $net['alias'] ?? null
                    ];
                }, $networks),
                'availableNetworks' => $available_networks
            ];
        } catch (Exception $e) {
            $result = ['networks' => [], 'availableNetworks' => [], 'error' => $e->getMessage()];
        }

        echo json_encode($result);
        break;

    default:
        http_response_code(400);
        echo json_encode(['error' => 'Invalid action']);
        break;
}
} catch (Throwable $error) {
    error_log('VM settings read failed: '.get_class($error));
    http_response_code(502);
    echo json_encode(['error'=>'Не удалось прочитать конфигурацию гостя']);
}
