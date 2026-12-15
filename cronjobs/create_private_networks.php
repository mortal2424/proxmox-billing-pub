<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/db.php';
$pdo=(new Database())->getConnection();
if (!in_array('--apply',$argv,true)) {
    $count=(int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name IN ('private_networks','private_network_members')")->fetchColumn();
    echo $count===2?"Private network schema ready\n":"Private network migration required: rerun with --apply\n";
    exit($count===2?0:2);
}
$pdo->exec(file_get_contents(__DIR__.'/../install/private-networks.sql'));
echo "Private network schema ready\n";
