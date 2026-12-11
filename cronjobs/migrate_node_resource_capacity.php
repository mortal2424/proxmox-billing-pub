<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/backup_database.php';
require_once __DIR__.'/../includes/node_resource_capacity.php';
$mode=$argv[1]??'--check';
if($argc>2||!in_array($mode,['--check','--apply-offline'],true)){fwrite(STDERR,"Usage: php cronjobs/migrate_node_resource_capacity.php [--check|--apply-offline]\nBack up the database before applying.\n");exit(2);}
try{
    if($mode==='--apply-offline')$lock=backupOperationLock(dirname(__DIR__));
    $pdo=(new Database())->getConnection();$pdo->exec('SET SESSION lock_wait_timeout=15');
    $result=nodeCapacityPolicySchema($pdo,$mode==='--apply-offline');
    echo json_encode($result,JSON_THROW_ON_ERROR),PHP_EOL;exit($result['ready']?0:1);
}catch(Throwable $error){fwrite(STDERR,'Node capacity migration failed: '.$error->getMessage().PHP_EOL);exit(1);}
