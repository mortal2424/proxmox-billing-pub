<?php
require_once __DIR__ . '/../includes/cli_only.php';

$lockHandle = fopen(sys_get_temp_dir() . '/proxmox-billing-cron-charge.lock', 'c');
if ($lockHandle === false || !flock($lockHandle, LOCK_EX | LOCK_NB)) {
    error_log('cron_charge.php: another billing run is already active');
    exit(0);
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/proxmox_functions.php';
require_once __DIR__ . '/../includes/billing_guest_state.php';
require_once __DIR__ . '/../includes/guest_card_pricing.php';

function billingGuestApi(PDO $pdo, int $nodeId): ProxmoxAPI
{
    $query = $pdo->prepare('SELECT * FROM proxmox_nodes WHERE id=? AND is_active=1');
    $query->execute([$nodeId]);
    $node = $query->fetch(PDO::FETCH_ASSOC);
    if (!$node) throw new RuntimeException('Billing node unavailable');
    return new ProxmoxAPI($node['hostname'],$node['username'],$node['password'],$node['ssh_port'] ?? 22,$node['node_name'],$nodeId,$pdo);
}

error_log("[".date('Y-m-d H:i:s')."] Starting cron_charge.php");

$db = new Database();
$pdo = $db->getConnection();

// 1. Получаем текущие цены на ресурсы
$resourcePrices = $pdo->query("SELECT * FROM resource_prices ORDER BY updated_at DESC LIMIT 1")->fetch();
if (!$resourcePrices) {
    $resourcePrices = [
        'price_per_hour_cpu' => 0.001000,
        'price_per_hour_ram' => 0.000010,
        'price_per_hour_disk' => 0.000050,
        'price_per_hour_lxc_cpu' => 0.000800,
        'price_per_hour_lxc_ram' => 0.000008,
        'price_per_hour_lxc_disk' => 0.000030
    ];
}

require_once __DIR__.'/../includes/service_capacity.php';
$serviceExclusion=serviceRuntimeReady($pdo)
    ? "AND NOT EXISTS (SELECT 1 FROM managed_instances mi WHERE mi.node_id=v.node_id AND mi.vmid=v.vm_id AND v.vm_type='qemu')"
    : '';

// 2. Получаем все ВМ (и running, и stopped) с названием тарифа
$vms = $pdo->query("
    SELECT v.*, u.id as user_id, u.balance, u.bonus_balance, 
           t.price as tariff_price, t.name as tariff_name, t.disk AS tariff_disk,
           t.vm_type as tariff_vm_type
    FROM vms v
    JOIN users u ON u.id = v.user_id
    LEFT JOIN tariffs t ON t.id = v.tariff_id
    WHERE v.status IN ('running', 'stopped', 'suspended') AND v.admin_managed=0 $serviceExclusion
")->fetchAll(PDO::FETCH_ASSOC);

foreach ($vms as $vm) {
    error_log("Processing VM #{$vm['vm_id']} (Type: {$vm['vm_type']}, Status: {$vm['status']})");
    
    $resumeLicense = null;
    $resumeLocked = false;
    $resumeAllowed = true;
    try {
        if ($vm['status'] === 'suspended') {
            try {
                $resumeLicense = homevladLicenseConfig();
                if ($resumeLicense !== null) {
                    homevladLicenseAcquire($pdo);
                    $resumeLocked = true;
                }
            } catch (DomainException $error) {
                $resumeAllowed = false;
            }
        }
        $pdo->beginTransaction();
        
        $user_id = (int)$vm['user_id'];
        // Lock and read the current balance, not the stale value from the initial VM list.
        $balanceStmt = $pdo->prepare('SELECT balance, bonus_balance, is_admin FROM users WHERE id = ? FOR UPDATE');
        $balanceStmt->execute([$user_id]);
        $currentUser = $balanceStmt->fetch(PDO::FETCH_ASSOC);
        if (!$currentUser) {
            throw new RuntimeException('Billing user not found: ' . $user_id);
        }
        $verifiedGuest = $pdo->prepare('SELECT id FROM vms
            WHERE id=? AND user_id=? AND node_id=? AND vm_type=? AND vm_id=? AND status=? FOR UPDATE');
        $verifiedGuest->execute([$vm['id'],$user_id,$vm['node_id'],$vm['vm_type'],$vm['vm_id'],$vm['status']]);
        if (!$verifiedGuest->fetchColumn()) {
            $pdo->rollBack();
            continue;
        }
        $amount = 0;
        $metadata = [];
        
        // Определяем цены в зависимости от типа VM
        $cpu_price = $vm['vm_type'] === 'lxc' ? $resourcePrices['price_per_hour_lxc_cpu'] : $resourcePrices['price_per_hour_cpu'];
        $ram_price = $vm['vm_type'] === 'lxc' ? $resourcePrices['price_per_hour_lxc_ram'] : $resourcePrices['price_per_hour_ram'];
        $disk_price = $vm['vm_type'] === 'lxc' ? $resourcePrices['price_per_hour_lxc_disk'] : $resourcePrices['price_per_hour_disk'];
        
        // 3. Рассчитываем стоимость в зависимости от статуса
        if ($vm['status'] == 'running') {
            if ($vm['is_custom']) {
                // Почасовая оплата для кастомных тарифов (CPU+RAM+Disk)
                $cpu_cost = $vm['cpu'] * $cpu_price;
                $ram_cost = $vm['ram'] * $ram_price;
                $disk_cost = $vm['disk'] * $disk_price;
                $amount = $cpu_cost + $ram_cost + $disk_cost;
                
                $metadata = [
                    'cpu' => $vm['cpu'],
                    'cpu_price' => $cpu_price,
                    'memory' => $vm['ram'],
                    'memory_price' => $ram_price,
                    'disk' => $vm['disk'],
                    'disk_price' => $disk_price,
                    'vm_type' => $vm['vm_type']
                ];
            } else {
                // Ежедневная оплата для готовых тарифов
                $extraDisk = guestExtraDiskGiB($vm);
                $amount = round($vm['tariff_price'] / 720 + $extraDisk * $disk_price, 6); // Переводим в почасовую
                $metadata = [
                    'tariff_name' => $vm['tariff_name'],
                    'tariff_price' => $vm['tariff_price'],
                    'extra_disk_gib' => $extraDisk,
                    'extra_disk_cost' => $extraDisk * $disk_price,
                    'vm_type' => $vm['vm_type']
                ];
            }
        } else {
            // Для остановленных ВМ - только плата за диск (10% от обычной цены)
            $disk_cost = $vm['disk'] * $disk_price * 0.1;
            $amount = round($disk_cost, 6);
            
            $metadata = [
                'disk' => $vm['disk'],
                'disk_price' => $disk_price * 0.1,
                'vm_type' => $vm['vm_type']
            ];
        }
        
        $metadata['guest_id'] = (int) $vm['id'];
        $metadata['node_id'] = (int) $vm['node_id'];
        $amount = round($amount, 6);
        error_log("Calculated amount for VM #{$vm['vm_id']}: {$amount}");

        if ($amount <= 0) {
            $pdo->commit();
            continue;
        }
        
        // 4. Сначала списываем с бонусного баланса (но не уходим в минус)
        $bonus_balance_used = min(max(0, (float)$currentUser['bonus_balance']), $amount);
        $remaining_amount = $amount - $bonus_balance_used;
        
        if ($bonus_balance_used > 0) {
            $pdo->prepare("UPDATE users SET bonus_balance = GREATEST(0, bonus_balance - ?) WHERE id = ?")
                ->execute([$bonus_balance_used, $user_id]);
            
            $pdo->prepare("
                INSERT INTO transactions (user_id, amount, type, description, balance_type, metadata)
                VALUES (?, ?, 'debit', ?, 'bonus', ?)
            ")->execute([
                $user_id,
                $bonus_balance_used,
                "Списание за " . ($vm['vm_type'] === 'lxc' ? 'контейнер' : 'ВМ') . " #{$vm['vm_id']} (" . ($vm['status'] == 'running' ? 'работает' : 'остановлен') . ")",
                json_encode($metadata)
            ]);
        }
        
        // 5. Затем списываем с основного баланса (если есть остаток)
        if ($remaining_amount > 0 && (float)$currentUser['balance'] > 0) {
            $main_balance_used = min(max(0, (float)$currentUser['balance']), $remaining_amount);
            
            $pdo->prepare("UPDATE users SET balance = balance - ? WHERE id = ?")
                ->execute([$main_balance_used, $user_id]);
            
            $pdo->prepare("
                INSERT INTO transactions (user_id, amount, type, description, balance_type, metadata)
                VALUES (?, ?, 'debit', ?, 'main', ?)
            ")->execute([
                $user_id,
                $main_balance_used,
                "Списание за " . ($vm['vm_type'] === 'lxc' ? 'контейнер' : 'ВМ') . " #{$vm['vm_id']} (" . ($vm['status'] == 'running' ? 'работает' : 'остановлен') . ")",
                json_encode($metadata)
            ]);
            
            $remaining_amount -= $main_balance_used;
        }
        
        // 6. Проверяем, достаточно ли средств было списано
        if ($remaining_amount > 0 && !$currentUser['is_admin']) {
            $api = billingGuestApi($pdo, (int) $vm['node_id']);
            $api->stopGuestIfRunning((int) $vm['vm_id'], $vm['vm_type']);
            updateBillingGuestState($pdo, (int)$vm['id'], 'Недостаточно средств на балансе');
            $pdo->prepare('INSERT INTO notifications (user_id,title,message,is_read) VALUES (?,?,?,0)')
                ->execute([$user_id, 'Гость приостановлен', "Недостаточно средств для гостя #{$vm['vm_id']}"]);
        } elseif ($vm['status'] == 'suspended') {
            // Если средств хватает, но ВМ приостановлена - возобновляем
            $balanceStmt = $pdo->prepare("SELECT balance, bonus_balance FROM users WHERE id = ?");
            $balanceStmt->execute([$user_id]);
            $current_balance = $balanceStmt->fetch(PDO::FETCH_ASSOC);
            $total_balance = (float)$current_balance['balance'] + (float)$current_balance['bonus_balance'];
            $required_balance = $amount * 24; // Проверяем на сутки вперед
            
            if ($resumeAllowed && $total_balance >= $required_balance && $resumeLicense !== null) {
                try {
                    homevladAssertLicense($pdo, $resumeLicense, ['vms_running'=>1]);
                } catch (DomainException $error) {
                    $resumeAllowed = false;
                }
            }
            if ($resumeAllowed && $total_balance >= $required_balance) {
                $api = billingGuestApi($pdo, (int) $vm['node_id']);
                $api->startBillingGuest((int) $vm['vm_id'], $vm['vm_type']);
                updateBillingGuestState($pdo, (int)$vm['id'], null);
            }
        }
        
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Error processing VM #{$vm['vm_id']}: " . $e->getMessage());
    } finally {
        if ($resumeLocked) homevladLicenseRelease($pdo);
    }
}

error_log("[".date('Y-m-d H:i:s')."] cron_charge.php completed");
echo "Charging completed successfully\n";