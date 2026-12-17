<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/haproxy_runtime.php';
$db=(new Database())->getConnection();
$db->exec('SET SESSION wait_timeout=7200');
if (!$db->query("SELECT GET_LOCK('homevlad.db.tasks',0)")->fetchColumn()) exit;
$db->exec("UPDATE managed_db_tasks SET state='error',payload='{}' WHERE state='running'");
foreach(serviceRows($db,"SELECT i.id,i.service_id FROM managed_instances i JOIN managed_services s ON s.id=i.service_id WHERE s.kind='database' AND i.state='active'") as $row) {
    try {
        withGuestOperationLocks(['service:'.$row['service_id']],fn()=>databaseMaintain($db,(int)$row['id']));
    } catch(Throwable $e) {error_log('DB task #'.$row['id'].' '.get_class($e).' line '.$e->getLine());}
}
