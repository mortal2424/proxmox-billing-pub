<?php
require __DIR__.'/../includes/cli_only.php'; require __DIR__.'/../includes/db.php';
$pdo=(new Database())->getConnection();
require __DIR__.'/../includes/node_setup_schema.php';
$result=nodeSetupSchema($pdo,in_array('--apply',$argv,true));
echo $result['ready']?"Node setup and managed guest schema ready\n":implode(', ',$result['missing'])." missing; rerun with --apply\n";
exit($result['ready']?0:2);
