<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/l3vpn.php';
$pdo = (new Database())->getConnection();
if (in_array('--apply', $argv, true)) {
    l3vpnMigrate($pdo);
}
$ready = l3vpnReady($pdo);
echo $ready ? "L3VPN schema ready\n" : "L3VPN schema required: rerun with --apply\n";
exit($ready ? 0 : 2);
