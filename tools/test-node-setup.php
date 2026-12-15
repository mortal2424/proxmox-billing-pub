<?php
require __DIR__.'/../includes/node_setup.php'; require __DIR__.'/../includes/admin_guest_import.php';
function setupReject(callable $f): void { try {$f();}catch(Throwable $e){return;}throw new RuntimeException('Unsafe setup accepted'); }
foreach (['pending','failed','running'] as $state) if (nodePreparedForPlacement(['setup_state'=>$state])) throw new RuntimeException('Unprepared node eligible');
if (!nodePreparedForPlacement(['setup_state'=>'ready']) || !nodePreparedForPlacement([])) throw new RuntimeException('Prepared/legacy node rejected');
$node=['hostname'=>'node.example.org','node_name'=>'node1','username'=>'homevlad-billing@pve!homevlad-node-1-v1','ssh_port'=>22];
$args=nodeSetupCommand($node,['/private/key','/private/known_hosts']);
if (end($args)!=='homevlad-setup node1 homevlad-billing@pve!homevlad-node-1-v1' || !in_array('StrictHostKeyChecking=yes',$args,true)) throw new RuntimeException('Unsafe SSH command');
foreach (['hostname'=>'-oProxyCommand=evil','node_name'=>'node;reboot','username'=>'root@pam!key;id','ssh_port'=>0] as $key=>$bad) setupReject(fn()=>nodeSetupCommand(array_replace($node,[$key=>$bad]),['/private/key','/private/known_hosts']));
assertGuestCanBeDeleted(['admin_managed'=>0]);
setupReject(fn()=>assertGuestCanBeDeleted(['admin_managed'=>1]));
echo "PASS required node setup, legacy compatibility, SSH host verification, command validation and durable managed guest deletion guard\n";
