<?php
require __DIR__.'/../includes/customer_network_view.php';
require __DIR__.'/../includes/external_network.php';

$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE TABLE proxmox_clusters (id INT,name TEXT);
CREATE TABLE proxmox_nodes (id INT,cluster_id INT,node_name TEXT);
CREATE TABLE vms (id INT,node_id INT,owner_url TEXT,user_id INT,hostname TEXT,vm_type TEXT,vm_id INT,status TEXT,network TEXT,sdn TEXT);
CREATE TABLE node_placement_pools (node_id INT,kind TEXT,pool_name TEXT,resource TEXT,display_name TEXT);
CREATE TABLE private_networks (id INT,node_id INT,user_id INT,name TEXT,subnet TEXT,state TEXT,nat_enabled INT,services_state TEXT);
CREATE TABLE private_network_members (network_id INT,vm_record_id INT,slot TEXT,mac TEXT,state TEXT);
CREATE TABLE l3vpn_networks (id INT,user_id INT,name TEXT,subnet TEXT,vlan INT,reserved_vlan INT,state TEXT);
CREATE TABLE l3vpn_nodes (vpn_id INT,network_id INT,node_name TEXT,zone_name TEXT,state TEXT);
INSERT INTO proxmox_clusters VALUES (1,'Север'),(2,'Юг');
INSERT INTO proxmox_nodes VALUES (8,1,'node-a'),(9,1,'node-b'),(10,2,'node-c');
INSERT INTO vms VALUES (1,8,'',15,'Веб','qemu',100,'running','vmbr0',''),
    (2,9,'',15,'Данные','lxc',101,'stopped','vmbr0',''),
    (3,10,'',25,'Чужой','qemu',100,'running','vmbr0','');
INSERT INTO node_placement_pools VALUES (8,'network','internet','vmbr0','Публичная сеть'),
    (9,'network','internet','vmbr0','Публичная сеть'),(9,'storage','storage','vmbr0','SSD');
INSERT INTO private_networks VALUES (4,8,15,'Сегмент A','10.44.0.0/24','ready',0,'off'),
    (5,9,15,'Сегмент B','10.44.0.0/24','attention',0,'off'),(6,10,25,'Скрытая сеть','10.45.0.0/24','ready',0,'off');
INSERT INTO private_network_members VALUES (4,1,'net1','02:00:00:00:00:10','ready'),(5,2,'net0','02:00:00:00:00:20','ready'),
    (4,3,'net1','02:00:00:00:00:30','ready');
INSERT INTO l3vpn_networks VALUES (11,15,'L3VPN базы данных','10.44.0.0/24',3101,3101,'active');
INSERT INTO l3vpn_nodes VALUES (11,4,'node-a','Север','ready'),(11,5,'node-b','Север','attention'),
    (11,NULL,'node-c','Юг','pending');");
$view=customerNetworkView($pdo,15,1,true,true);
if (count((array)$view['resources'])!==2 || count($view['external'])!==1 ||
    $view['external'][0]['label']!=='Публичная сеть' || count($view['private'])!==1 ||
    count($view['private'][0]['segments'])!==3 || count($view['private'][0]['segments'][0]['ports'])!==1 ||
    str_contains(json_encode($view,JSON_UNESCAPED_UNICODE),'Чужой')) throw new RuntimeException('Incorrect topology, pool mapping, or owner scope');

$pools=customerNetworkPoolIndex($pdo,[8,9]);
$first=customerExternalIdentity($pools[8],['node_id'=>8,'zone_id'=>1],'vmbr0');
$second=customerExternalIdentity($pools[9],['node_id'=>9,'zone_id'=>1],'vmbr0');
if ($first['group']!==$second['group'] || $first['segment']===$second['segment']) throw new RuntimeException('Pool grouped as a shared L2 segment');
$sdn=customerExternalIdentity(['vlan/test'=>['public'=>'SDN тест']],['node_id'=>8,'zone_id'=>1,'sdn'=>'vlan/test'],'test');
$ambiguous=customerExternalIdentity(['vmbr0'=>['a'=>'A','b'=>'B']],['node_id'=>8,'zone_id'=>1],'vmbr0');
if ($sdn['label']!=='SDN тест' || $ambiguous['mapped'] || $ambiguous['label']!=='vmbr0') throw new RuntimeException('Wrong mapping behavior');
$port=externalNetworkDetails(['net1'=>'virtio=02:00:00:00:00:10,bridge=vmbr0','ipconfig1'=>'ip=192.0.2.10/24'],[],'net1');
if ($port['ip']!=='192.0.2.10' || $port['mac']!=='02:00:00:00:00:10') throw new RuntimeException('Per-port IP lookup failed');
echo "PASS pool names, distinct segments, private and L3VPN edges, per-port IPs and customer isolation\n";
