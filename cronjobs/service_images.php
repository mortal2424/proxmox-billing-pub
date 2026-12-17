<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/haproxy_runtime.php';
$db=(new Database())->getConnection();
$db->exec('SET SESSION wait_timeout=3600');
if (!$db->query("SELECT GET_LOCK('homevlad.service.images',0)")->fetchColumn()) exit;
$db->exec('SET SESSION wait_timeout=21600');
require_once __DIR__.'/../includes/node_service_cleanup.php';
foreach(serviceRows($db,'SELECT * FROM node_service_cleanup ORDER BY changed,node_id') as $job){
    try{
        withGuestOperationLocks(['placement-node:'.$job['node_id']],fn()=>nodeCleanFamily($db,$job));
    }catch(Throwable $e){
        $db->prepare("UPDATE node_service_cleanup SET state='error' WHERE node_id=? AND family=?")->execute([$job['node_id'],$job['family']]);
        error_log('Node cleanup '.$job['node_id'].' '.$job['family'].' '.get_class($e).' line '.$e->getLine());
    }
}
foreach (['haproxy','pgsql','mysql','storage'] as $family) verifyImageUploads($family);
try {
    syncImageRepository();
} catch(Throwable $e) {
    error_log('Image archive sync failed: '.get_class($e).' line '.$e->getLine());
}
foreach (serviceRows($db,"SELECT * FROM service_image_jobs WHERE state IN ('queued','running') ORDER BY changed,node_id") as $job) {
    $id=(int)$job['node_id'];
    $q=$db->prepare("UPDATE service_image_jobs SET state='running' WHERE node_id=? AND desired=? AND state IN ('queued','running')");
    $q->execute([$id,$job['desired']]);
    if (!$q->rowCount() && $job['state']!=='running') continue;
    try {
        installServiceImage($db,$job);
    } catch(Throwable $e) {
        $db->prepare("UPDATE service_image_jobs SET state='error' WHERE node_id=? AND state='running' AND desired=?")->execute([$id,$job['desired']]);
        error_log("Service image failed on node ".$id." ".get_class($e)." line ".$e->getLine());
    }
}
foreach (serviceRows($db,"SELECT * FROM database_image_jobs WHERE state IN ('queued','running') ORDER BY changed,node_id,engine") as $job) {
    $key=[$job['node_id'],$job['engine'],$job['desired']];
    $q=$db->prepare("UPDATE database_image_jobs SET state='running' WHERE node_id=? AND engine=? AND desired=? AND state IN ('queued','running')");
    $q->execute($key);
    if (!$q->rowCount() && $job['state']!=='running') continue;
    try {
        installServiceImage($db,$job);
    } catch(Throwable $e) {
        $db->prepare("UPDATE database_image_jobs SET state='error' WHERE node_id=? AND engine=? AND desired=? AND state='running'")->execute($key);
        error_log('DB image failed '.implode(' ',$key).' '.get_class($e).' line '.$e->getLine());
    }
}
