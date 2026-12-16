<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/cli_only.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/payment_settings.php';

if (DB_HOST !== '127.0.0.1' || DB_NAME !== 'homevlad_browser') {
    throw new RuntimeException('An isolated browser database is required');
}

$db = (new Database())->getConnection();
$account = $db->prepare("INSERT INTO users
    (email, phone, full_name, password_hash, first_name, last_name, balance, is_admin, is_active, email_verified)
    VALUES (?, '+70000000000', ?, ?, 'Тест', 'Интерфейс', 2350, ?, 1, 1)");
$sessions = [];
$users = [];
foreach (['admin'=>1, 'customer'=>0, 'fresh'=>0] as $key=>$admin) {
    $account->execute([$key.'@example.invalid', "Тестовый аккаунт $key", password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), $admin]);
    $users[$key] = (int) $db->lastInsertId();
    $query = $db->prepare('SELECT id, email, full_name, is_active, is_admin, auth_generation, balance FROM users WHERE id=?');
    $query->execute([$users[$key]]);
    session_id(bin2hex(random_bytes(24)));
    session_start();
    $_SESSION = ['user'=>$query->fetch(PDO::FETCH_ASSOC)];
    $sessions[$key] = session_id();
    session_write_close();
}
$db->exec("INSERT INTO proxmox_clusters (name, description) VALUES ('Тестовая зона', 'Изолированный браузерный стенд')");
$cluster = (int) $db->lastInsertId();
$db->exec("INSERT INTO proxmox_nodes
    (cluster_id, node_name, hostname, api_port, is_active, available_for_users, status)
    VALUES ($cluster, 'node-fixture', '127.0.0.1', 9, 0, 0, 'offline')");
$node = (int) $db->lastInsertId();
$guest = $db->prepare("INSERT INTO vms (user_id, vm_id, node_id, hostname, cpu, ram, disk,
    network, storage, status, ip_address, vm_type)
    VALUES (?, ?, ?, ?, 2, 4096, 40, 'vmbr0', 'fixture-storage', ?, ?, ?)");
foreach (['customer', 'admin'] as $key) {
    $guest->execute([$users[$key], 300 + $users[$key], $node, 'demo-compute-'.$key, 'running', '192.0.2.34', 'qemu']);
    $guest->execute([$users[$key], 400 + $users[$key], $node, 'demo-lxc-'.$key, 'stopped', '2001:db8:177:1234::42', 'lxc']);
}
$credit = $db->prepare("INSERT INTO transactions (user_id, amount, type, description, balance_type)
    VALUES (?, 1500, 'credit', 'Тестовое пополнение', 'main'),
           (?, 18.40, 'debit', 'Тестовое списание', 'main')");
$credit->execute([$users['customer'], $users['customer']]);
savePanelPaymentSettings($db, [
    'invoice_style'=>'classic',
    'sbp_recipient'=>'Синтетический получатель',
    'sbp_bank'=>'Тестовый банк',
    'sbp_phone'=>'+70000000000',
]);
echo json_encode(['cookie'=>session_name(), 'sessions'=>$sessions, 'users'=>$users], JSON_THROW_ON_ERROR);
