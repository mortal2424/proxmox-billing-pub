<?php
require_once __DIR__ . '/../includes/cli_only.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/node_health.php';

$lock = fopen(sys_get_temp_dir() . '/homevlad-node-health.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);
}
$pdo = (new Database())->getConnection();
$nodes = $pdo->query('SELECT id, cluster_id, is_active, hostname, api_port, node_name, username, password
    FROM proxmox_nodes WHERE is_active = 1')->fetchAll(PDO::FETCH_ASSOC);
foreach ($nodes as $node) {
    $status = probeNodeHealth($node);
    saveNodeHealthCheck((new Database())->getConnection(), $node, $status);
}
flock($lock, LOCK_UN);
fclose($lock);
