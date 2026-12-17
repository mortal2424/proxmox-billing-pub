<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/load_balancer.php';

require_once __DIR__.'/../includes/managed_database.php';
$db=(new Database())->getConnection();
$lb=new LoadBalancer();
$database=new ManagedDatabase();
$providers=[$lb->kind()=>$lb,$database->kind()=>$database];
$db->exec('SET SESSION wait_timeout=300');
$until=time()+45;
while (time()<$until && serviceWork($db,$providers)) {}
