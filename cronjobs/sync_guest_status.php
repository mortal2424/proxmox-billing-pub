<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/ProxmoxApiClient.php';
require_once __DIR__.'/../includes/guest_operation_lock.php';

$apply = ($argv[1] ?? '') === '--apply';
$pdo = (new Database())->getConnection();
$nodes = $pdo->query('SELECT * FROM proxmox_nodes WHERE is_active=1')->fetchAll(PDO::FETCH_ASSOC);
$checked = $changed = $errors = 0;
foreach ($nodes as $node) {
    $id = (int)$node['id'];
    $base = '/nodes/'.rawurlencode($node['node_name']);
    foreach (['qemu','lxc'] as $type) {
        try {
            $db = (new Database())->getConnection();
            $q = $db->prepare("SELECT id,user_id,vm_id,status FROM vms WHERE node_id=? AND vm_type=? AND status IN ('running','stopped')");
            $q->execute([$id,$type]);
            $guests = $q->fetchAll(PDO::FETCH_ASSOC);
            if (!$guests) continue;
            $api = new ProxmoxApiClient($node, 6);
            $list = $api->request('GET', "$base/$type");
            if (!is_array($list)) throw new RuntimeException('Invalid list');
            $live = array_column($list, null, 'vmid');
            foreach ($guests as $guest) {
                $vmid = (int)$guest['vm_id'];
                $item = $live[$vmid] ?? null;
                if (!$item || !empty($item['template']) || !empty($item['lock'])
                    || !in_array($item['status'] ?? null,['running','stopped'],true)) continue;
                $checked++;
                if ($item['status'] === $guest['status']) continue;
                try {
                    // Verify a mismatch again under the same locks as the power controls.
                    $changed += withGuestOperationLocks(['user:'.$guest['user_id'],"guest:$id:$type:$vmid"],
                        static function() use ($api,$base,$id,$node,$type,$vmid,$guest,$item,$apply) {
                            $current = $api->request('GET', "$base/$type/$vmid/status/current");
                            if (($current['status'] ?? null) !== $item['status'] || !empty($current['lock'])
                                || !empty($current['template']) || in_array($current['qmpstatus'] ?? '', ['paused','suspended','prelaunch'], true)) return 0;
                            if ($apply) {
                                $db = (new Database())->getConnection();
                                $update = $db->prepare('UPDATE vms v JOIN proxmox_nodes n ON n.id=v.node_id
                                    SET v.status=? WHERE v.id=? AND v.user_id=? AND v.node_id=? AND v.vm_type=? AND v.vm_id=?
                                    AND v.status=? AND n.is_active=1 AND n.hostname=? AND n.node_name=?');
                                $update->execute([$current['status'],$guest['id'],$guest['user_id'],$id,$type,$vmid,
                                    $guest['status'],$node['hostname'],$node['node_name']]);
                                if (!$update->rowCount()) return 0;
                            }
                            echo ($apply?'Updated':'Preview')." node=$id $type=$vmid ".$guest['status'].' -> '.$current['status'].PHP_EOL;
                            return 1;
                        });
                } catch (Throwable $e) {
                    $errors++;
                    error_log("Status check deferred node=$id $type=$vmid ".get_class($e));
                }
            }
        } catch (Throwable $e) {
            $errors++;
            error_log("Status check failed node=$id type=$type ".get_class($e));
        }
    }
}
if (!$apply || $changed || $errors) echo "checked=$checked differences=$changed errors=$errors\n";
exit($errors ? 1 : 0);
