<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/l3vpn.php';

if (!in_array('--run',$argv,true)) {
    fwrite(STDERR,"Usage: php cronjobs/cleanup_l3vpn.php --run\n");
    exit(2);
}
$pdo=(new Database())->getConnection();
if (!l3vpnReady($pdo)) exit(0);

withGuestOperationLocks(['l3vpn-cleanup-worker'],static function()use($pdo): void {
    $rows=$pdo->query("SELECT n.vpn_id,n.node_id FROM l3vpn_nodes n
        JOIN l3vpn_networks v ON v.id=n.vpn_id
        WHERE v.state='deleting' AND v.reserved_vlan IS NOT NULL AND n.state<>'removed'
        ORDER BY n.cleanup_checked_at,n.vpn_id,n.node_id LIMIT 12")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $row) {
        $vpn=(int)$row['vpn_id'];
        $node=(int)$row['node_id'];
        $pdo->prepare('UPDATE l3vpn_nodes SET cleanup_checked_at=CURRENT_TIMESTAMP WHERE vpn_id=? AND node_id=?')->execute([$vpn,$node]);
        try {
            l3vpnAdminApply($pdo,0,$vpn,$node,'cleanup');
        } catch (Throwable $error) {
            error_log("L3VPN cleanup still pending: VPN #$vpn node #$node (".get_class($error).') '.$error->getMessage());
        }
    }
});
