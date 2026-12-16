<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/l3vpn_ip_worker.php';

$db=(new Database())->getConnection();
if (($argv[1]??'')==='--migrate') {
    $db->exec(file_get_contents(__DIR__.'/../install/l3vpn-guest-ips.sql'));
    exit;
}
if (($argv[1]??'')!=='--run' || !vpnIpReady($db)) exit(2);
try {
    withGuestOperationLocks(['vpn-ip-worker'],static function() use ($db) {
        $db->exec("UPDATE l3vpn_guest_ips SET state='failed',message='Проверьте адрес после прерывания задания.' WHERE state='running'");
        $jobs=$db->query("SELECT j.*,p.user_id,m.mac FROM l3vpn_guest_ips j
            JOIN private_networks p ON p.id=j.network_id
            JOIN private_network_members m ON m.network_id=j.network_id AND m.vm_record_id=j.vm_record_id
            JOIN vms v ON v.id=j.vm_record_id AND v.user_id=p.user_id
            WHERE j.state='queued' AND v.status='running' ORDER BY j.requested_at LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($jobs as $j) {
            $db=(new Database())->getConnection();
            $match=' WHERE network_id=? AND vm_record_id=? AND vpn_id=? AND EXISTS (
                SELECT 1 FROM private_network_members m WHERE m.mac=? AND m.network_id=l3vpn_guest_ips.network_id AND m.vm_record_id=l3vpn_guest_ips.vm_record_id)';
            $values=[$j['network_id'],$j['vm_record_id'],$j['vpn_id'],$j['mac']];
            $q=$db->prepare("UPDATE l3vpn_guest_ips SET state='running'".$match." AND state='queued'");
            $q->execute($values);
            if (!$q->rowCount()) continue;
            try {
                $message=vpnIpApply($db,(int)$j['user_id'],(int)$j['network_id'],(int)$j['vm_record_id']);
                $state='ready';
            } catch (Throwable $e) {
                $message=$e instanceof DomainException ? $e->getMessage() : 'Не удалось проверить адрес. Убедитесь, что QEMU Guest Agent запущен.';
                $state='failed';
                error_log('L3VPN IP job guest='.$j['vm_record_id'].' error='.get_class($e));
            }
            $db=(new Database())->getConnection();
            $db->prepare('UPDATE l3vpn_guest_ips SET state=?,message=?'.$match." AND state='running'")
                ->execute([$state,$message,...$values]);
        }
    });
} catch (RuntimeException $e) {
    if (!str_contains($e->getMessage(),'Уже выполняется')) throw $e;
}
