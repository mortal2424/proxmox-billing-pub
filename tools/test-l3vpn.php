<?php
require __DIR__.'/../includes/l3vpn.php';
require __DIR__.'/../includes/external_network.php';

function verify(bool $ok,string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

function rejects(callable $run): void
{
    try { $run(); } catch (DomainException) { return; }
    throw new RuntimeException('Expected operation to refuse');
}

$active=['state'=>'active'];
$ready=array_map(fn($id)=>['node_id'=>$id,'network_id'=>10+$id,'state'=>'ready'],[1,2,3]);
verify(l3vpnNodeRemovalGuard($active,$ready,2)['network_id']===12,'Wrong segment');
rejects(fn()=>l3vpnNodeRemovalGuard($active,array_slice($ready,0,2),1));
rejects(fn()=>l3vpnNodeRemovalGuard($active,$ready,4));
rejects(fn()=>l3vpnNodeRemovalGuard(['state'=>'pending'],$ready,1));
$ready[0]['state']='removing';
rejects(fn()=>l3vpnNodeRemovalGuard($active,$ready,2));
verify(l3vpnNodeRemovalGuard($active,$ready,1,true)['network_id']===11,'Worker cannot finish removal');

class NetworkTestDatabase extends PDO
{
    public function prepare(string $query,array $options=[]): PDOStatement|false
    {
        $query=str_replace('FIND_IN_SET(?, z.allowed_user_ids)',"INSTR(',' || z.allowed_user_ids || ',', ',' || ? || ',')",$query);
        return parent::prepare($query,$options);
    }
}
$pdo=new NetworkTestDatabase('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE proxmox_clusters (id INT,name TEXT,is_active INT,maintenance_mode INT,allowed_user_ids TEXT);
CREATE TABLE proxmox_nodes (id INT,cluster_id INT,node_name TEXT,is_active INT,available_for_users INT,setup_state TEXT);
CREATE TABLE vms (node_id INT,user_id INT,vm_type TEXT,status TEXT);
CREATE TABLE l3vpn_networks(id INTEGER PRIMARY KEY,user_id INT,vlan INT,reserved_vlan INT UNIQUE,name TEXT,subnet TEXT,state TEXT,ticket_id INT);
CREATE TABLE l3vpn_nodes(vpn_id INT,node_id INT,zone_id INT,zone_name TEXT,node_name TEXT,trunk TEXT,network_id INT,state TEXT);
CREATE TABLE l3vpn_history(vpn_id INT,user_id INT,actor_id INT,event TEXT,detail TEXT);
CREATE TABLE tickets(id INTEGER PRIMARY KEY,user_id INT,subject TEXT,message TEXT,department TEXT,priority TEXT,status TEXT);');
$pdo->exec('ALTER TABLE proxmox_nodes ADD COLUMN l3vpn_bridge TEXT');
$pdo->exec("INSERT INTO proxmox_clusters VALUES (1,'Зона 1',1,0,NULL),(2,'Зона 2',1,0,'10'),(3,'Тест',1,0,'20');
INSERT INTO proxmox_nodes(id,cluster_id,node_name,is_active,available_for_users,setup_state) VALUES (1,1,'one',1,1,'ready'),(2,2,'two',1,1,'ready'),(3,1,'foreign',1,1,'ready'),
(4,3,'hidden',1,1,'ready'),(5,1,'removed',1,1,'ready'),(6,1,'disabled',1,0,'ready');
INSERT INTO vms VALUES (1,10,'qemu','running'),(2,10,'lxc','suspended'),(3,20,'lxc','running'),
(4,10,'qemu','running'),(5,10,'qemu','deleted'),(6,10,'lxc','running');");
verify(array_keys(customerNetworkNodes($pdo,10))===[1,2],'The picker leaked unavailable or unowned nodes');
verify(array_keys(l3vpnCustomerNodes($pdo,10,['trunks'=>[2=>'bond1',3=>'bond1',4=>'bond1',6=>'bond1']]))===[3,2],'The picker accepted a node without a trunk');
$pdo->exec('ALTER TABLE vms ADD COLUMN project_id INT DEFAULT 0');
$pdo->exec('UPDATE vms SET project_id=7 WHERE node_id=1');
$config=['trunks'=>array_fill(1,6,'vmbr0')];
verify(array_keys(l3vpnCustomerNodes($pdo,10,$config,7))===[1],'Project should only see its own node');
verify(array_keys(l3vpnCustomerNodes($pdo,10,$config,0))===[2],'Personal project leaked nodes');
verify(l3vpnCustomerNodes($pdo,10,$config,8)===[],'Empty project leaked nodes');
echo "PASS L3VPN project host isolation\n";
verify(l3vpnNodeIds(['2','1','2'])===[1,2],'Node selection was not canonical');
verify(l3vpnPickVlan([],1,4094)===2,'VLAN 1 was allocated');
$confirmation=['state'=>'provisioned','reserved_vlan'=>2];$confirmedNodes=[['node_id'=>1,'state'=>'ready','network_id'=>11],['node_id'=>2,'state'=>'ready','network_id'=>12]];
l3vpnAssertConfirmable($confirmation,$confirmedNodes);
rejects(static fn()=>l3vpnAssertConfirmable(['state'=>'pending','reserved_vlan'=>2],$confirmedNodes));
rejects(static fn()=>l3vpnAssertConfirmable($confirmation,[$confirmedNodes[0]]));
rejects(static fn()=>l3vpnAssertConfirmable($confirmation,[$confirmedNodes[0],['node_id'=>2,'state'=>'attention','network_id'=>12]]));
rejects(static fn()=>l3vpnAssertConfirmable($confirmation,[$confirmedNodes[0],['node_id'=>2,'state'=>'ready','network_id'=>null]]));
$pdo->exec('CREATE TABLE users(id INT,is_admin INT,is_active INT);INSERT INTO users VALUES(10,0,1)');
rejects(static fn()=>l3vpnConfirmConnectivity($pdo,10,7));
$pdo->exec("UPDATE proxmox_nodes SET l3vpn_bridge='vmbr0' WHERE id IN (1,2)");
$bridgeConfig=l3vpnConfig($pdo);
verify($bridgeConfig['first_vlan']===2&&$bridgeConfig['last_vlan']===4094&&$bridgeConfig['trunks'][1]==='vmbr0','Configured external bridges were ignored');
rejects(static fn()=>l3vpnNodeIds(['1','bad']));

$interfaces=['bond1'=>['iface'=>'bond1','type'=>'bond','active'=>1],
    'bond1.100'=>['iface'=>'bond1.100','type'=>'vlan','vlan-id'=>100],
    'vmbr9'=>['iface'=>'vmbr9','type'=>'bridge','bridge_ports'=>'enp1s0.101']];
$request=static function(string $method,string $path,array $parameters=[]): array {
    return match ($path) {
        '/access/permissions'=>['/nodes/beta'=>['Sys.Audit'=>1],'/vms'=>['VM.Audit'=>1],'/sdn/zones'=>['SDN.Audit'=>1]],
        '/cluster/sdn/vnets'=>[['tag'=>102]],
        '/nodes/beta/qemu'=>[['vmid'=>31]],
        '/nodes/beta/lxc'=>[],
        '/nodes/beta/qemu/31/config'=>isset($parameters['current'])
            ? ['digest'=>'ok','net0'=>'virtio=00:11:22:33:44:55,bridge=vmbr0,tag=103']
            : ['digest'=>'ok','net0'=>'virtio=00:11:22:33:44:55,bridge=vmbr0,trunks=104-105;109'],
        default=>throw new RuntimeException($path),
    };
};
$used=l3vpnInventory($request,$interfaces,'/nodes/beta','bond1')+[106=>true];
verify(l3vpnPickVlan($used,100,110)===107,'A host, SDN, guest or reserved VLAN was reused');
rejects(static fn()=>l3vpnPickVlan($used,100,106));
rejects(static fn()=>l3vpnInventory($request,array_replace_recursive($interfaces,[
    'vmbr9'=>['bridge_ports'=>'bond1']]),'/nodes/beta','bond1'));
$bridged=$interfaces+['vmbr0'=>['iface'=>'vmbr0','type'=>'bridge','active'=>1,'address'=>'192.0.2.1','bridge_ports'=>'eno1']];
verify(isset(l3vpnInventory($request,$bridged,'/nodes/beta','vmbr0')[103]),'External bridge with management IP was rejected or guest VLAN was ignored');
rejects(static fn()=>l3vpnInventory($request,array_replace_recursive($bridged,['vmbr0'=>['comments'=>'HomeVlad private '.str_repeat('a',32)]]),'/nodes/beta','vmbr0'));

$vpn=['id'=>7,'user_id'=>10,'vlan'=>107,'subnet'=>'10.42.0.0/24','name'=>'Зоны'];
$pdo->exec("INSERT INTO l3vpn_networks VALUES (7,10,107,107,'Зоны','10.42.0.0/24','pending',NULL)");
rejects(static fn()=>l3vpnOwned($pdo,7,20));
$ticket=l3vpnTicket($pdo,$vpn,'Настройка сети',[
    ['zone_name'=>'Зона 1','node_id'=>1,'node_name'=>'one','trunk'=>'bond1'],
    ['zone_name'=>'Зона 2','node_id'=>2,'node_name'=>'two','trunk'=>'bond2'],
]);
l3vpnAudit($pdo,$vpn,10,'requested',['ticket'=>$ticket]);
$body=$pdo->query('SELECT message FROM tickets')->fetchColumn();
verify(str_contains($body,'VLAN 107')&&str_contains($body,'Зона 2 · two'),'Ticket misses topology or VLAN number');
$pdo->exec("INSERT INTO l3vpn_nodes VALUES (7,2,1,'Зона 1','two','vmbr0',NULL,'pending')");
$ticket=l3vpnProvisionRequest($pdo,$vpn,10,[['node_id'=>2]],'Автонастройка',static function(PDO $db,int $vpnId,int $nodeId):void{
    $db->prepare("UPDATE l3vpn_nodes SET state='ready' WHERE vpn_id=? AND node_id=?")->execute([$vpnId,$nodeId]);
});
verify((int)$pdo->query('SELECT ticket_id FROM l3vpn_networks WHERE id=7')->fetchColumn()===$ticket,'Provisioning did not attach ticket');
$text=$pdo->query('SELECT message FROM tickets ORDER BY id DESC LIMIT 1')->fetchColumn();
verify(str_contains($text,'VLAN 107')&&str_contains($text,'vmbr0')&&str_contains($text,'ready'),'Ticket was created before confirmed provisioning');
l3vpnProvisionRequest($pdo,$vpn,10,[['node_id'=>2]],'Сбой',static function(){throw new RuntimeException('simulated API failure');});
verify(str_contains($pdo->query('SELECT message FROM tickets ORDER BY id DESC LIMIT 1')->fetchColumn(),'требуется проверка администратора'),'Partial failure did not produce support context');
$pdo->exec('DELETE FROM l3vpn_nodes WHERE vpn_id=7');
$pdo->exec("UPDATE l3vpn_networks SET state='deleting' WHERE id=7;
INSERT INTO l3vpn_nodes VALUES (7,1,1,'Зона 1','one','bond1',5,'attention')");
$locks=sys_get_temp_dir().'/homevlad-l3vpn-test-'.bin2hex(random_bytes(8));
putenv('PROXMOX_GUEST_LOCK_DIR='.$locks);
try {
    rejects(static fn()=>l3vpnAdminRelease($pdo,99,7));
    verify((int)$pdo->query('SELECT reserved_vlan FROM l3vpn_networks WHERE id=7')->fetchColumn()===107,
        'An unconfirmed node lost its reservation');
} finally {
    foreach (glob($locks.'/*.lock')?:[] as $lock) unlink($lock);
    if (is_dir($locks)) rmdir($locks);
}
$pdo->exec("UPDATE l3vpn_networks SET reserved_vlan=NULL,state='released' WHERE id=7");
rejects(static fn()=>l3vpnOwned($pdo,7,10));
$pdo->exec("INSERT INTO l3vpn_networks VALUES (8,20,107,107,'Другой','10.42.0.0/24','pending',NULL)");
verify((int)$pdo->query('SELECT user_id FROM l3vpn_history')->fetchColumn()===10,'Previous ownership was lost');
try {
    $pdo->exec("INSERT INTO l3vpn_networks VALUES (9,30,107,107,'Дубликат','10.42.0.0/24','pending',NULL)");
    throw new RuntimeException('Duplicate reservation allowed');
} catch (PDOException $error) {
    verify($error->getCode()==='23000','Unexpected database error');
}

$bridge=['bridge'=>'vmbr123456789','transport_port'=>'bond1.107','marker'=>str_repeat('a',32)];
$vlan=['iface'=>'bond1.107','type'=>'vlan','comments'=>'HomeVlad private '.$bridge['marker'].' VLAN','active'=>1];
l3vpnVlanSafe($vlan,$bridge,107);
rejects(static fn()=>l3vpnVlanSafe(array_replace($vlan,['vlan-id'=>108]),$bridge,107));
privateNetworkDiffSafe("+iface vmbr123456789 inet manual\n+bridge-ports bond1.107\n+iface bond1.107 inet manual\n",$bridge,false);
rejects(static fn()=>privateNetworkDiffSafe("+iface vmbr123456789 inet manual\n+bridge-ports bond1.108\n",$bridge,false));

$details=externalNetworkDetails(['net0'=>'virtio=02:00:00:00:00:01,bridge=vmbr0,tag=120'],[
    ['name'=>'eth0','hardware-address'=>'02:00:00:00:00:01','inet'=>'192.0.2.10/24','inet6'=>'2001:db8::10/64'],
    ['name'=>'eth1','hardware-address'=>'02:00:00:00:00:02','inet'=>'10.42.0.2/24'],
]);
verify($details===['name'=>'vmbr0','mac'=>'02:00:00:00:00:01','ip'=>'192.0.2.10, 2001:db8::10','vlan'=>120],'External IPs did not match the correct MAC');
echo "PASS owned nodes, common VLAN inventory, ownership history, tickets, bridge restrictions and external adapter IPs\n";
