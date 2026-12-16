<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/l3vpn_jobs.php';
if (($argv[1]??'')!=='--run') exit(2);
withGuestOperationLocks(['l3vpn-job-worker'],static function(){
    $db=(new Database())->getConnection();
    if (!vpnQueueReady($db)) return;
    $pending=$db->query("SELECT n.vpn_id,n.node_id FROM l3vpn_nodes n JOIN l3vpn_networks v ON v.id=n.vpn_id
        WHERE v.state='active' AND n.state='removing' ORDER BY n.vpn_id LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($pending as $item) {
        try {
            l3vpnAdminApply($db,0,(int)$item['vpn_id'],(int)$item['node_id'],'detach_node');
        } catch (Throwable $e) {
            error_log('L3VPN removal requires review: network '.(int)$item['vpn_id'].' node '.(int)$item['node_id'].' '.get_class($e));
            $db=(new Database())->getConnection();
            $db->prepare("UPDATE l3vpn_nodes SET state='remove_error' WHERE vpn_id=? AND node_id=? AND state='removing'")
                ->execute([$item['vpn_id'],$item['node_id']]);
        }
        $db=(new Database())->getConnection();
    }
    // Only one worker owns this lock. A stopped job may already have modified Proxmox.
    $db->exec("UPDATE l3vpn_jobs SET state='failed',active_key=NULL WHERE state='running'");
    $until=time()+50;
    do {
        $job=$db->query("SELECT * FROM l3vpn_jobs WHERE state='queued' ORDER BY id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if (!$job) break;
        $id=(int)$job['id'];
        $db->prepare("UPDATE l3vpn_jobs SET state='running' WHERE id=?")->execute([$id]);
        $ticket=null;
        try {
            $owner=(int)$job['user_id'];
            $q=$db->prepare('SELECT 1 FROM users WHERE id=? AND is_active=1');
            $q->execute([$owner]);
            if (!$q->fetchColumn()) throw new DomainException('Account disabled');
            [$vpnId,$ids,$name,$subnet]=json_decode($job['payload'],true,16,JSON_THROW_ON_ERROR);
            $ticket=l3vpnRequest($db,$owner,$vpnId,$ids,$name,$subnet,(int)($job['project_id']??0));
            $db=(new Database())->getConnection();
            $q=$db->prepare('SELECT state FROM l3vpn_networks WHERE user_id=? AND ticket_id=?');
            $q->execute([$owner,$ticket]);
            $state=$q->fetchColumn()==='provisioned'?'done':'review';
        } catch(Throwable $e) {
            error_log('L3VPN job #'.$id.' failed: '.get_class($e).' '.$e->getMessage());
            $db=(new Database())->getConnection();
            $state='failed';
        }
        $db->prepare('UPDATE l3vpn_jobs SET state=?,ticket_id=?,active_key=NULL WHERE id=?')->execute([$state,$ticket,$id]);
    } while(time()<$until);
});
