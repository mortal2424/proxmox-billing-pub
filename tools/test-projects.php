<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/project_management.php';
$db=(new Database())->getConnection();
$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
// Every table used below is connection-local. Never insert fixtures into persistent tables.
foreach(['users','vms','private_networks','l3vpn_networks','l3vpn_jobs','l3vpn_nodes','private_network_members','cloud_projects','project_members','project_invites','project_events'] as $table) {
    $ddl=$db->query("SHOW CREATE TABLE $table")->fetch(PDO::FETCH_NUM)[1];
    $ddl=preg_replace('/,\s*CONSTRAINT [^\n]+FOREIGN KEY[^,\n]+/','',$ddl);
    if (!str_starts_with($ddl,'CREATE TABLE ')) throw new LogicException('Unexpected schema');
    $db->exec('CREATE TEMPORARY TABLE '.substr($ddl,13));
}
function expectDeny(callable $fn):void {
    try {$fn();} catch(DomainException $e) {return;}
    throw new LogicException('Expected a denial');
}
function projectAssert($value):void {if (!$value) throw new LogicException('Assertion failed');}
foreach ([1,2,3] as $id) $db->prepare("INSERT INTO users (id,email,phone,first_name,last_name,password_hash,is_active,email_verified) VALUES(?,?,'','project','test','!',1,1)")->execute([$id,"user$id@example.invalid"]);
$p=projectManage($db,1,0,['action'=>'create','name'=>'Red']);
$b=projectManage($db,1,0,['action'=>'create','name'=>'Blue']);
$rename=['action'=>'rename','name'=>'Мой дом'];
projectManage($db,1,0,$rename);
projectAssert(projectList($db,1)[0]['name']==='Мой дом');
projectAssert(projectList($db,2)[0]['name']==='Личный проект');
expectDeny(fn()=>projectManage($db,1,$p,$rename));
expectDeny(fn()=>projectManage($db,1,0,['name'=>'Blue']+$rename));
expectDeny(fn()=>projectManage($db,1,0,['name'=>'   ']+$rename));
expectDeny(fn()=>projectManage($db,1,$p,['name'=>str_repeat('x',81)]+$rename));
expectDeny(fn()=>projectResolve($db,2,$p));
projectManage($db,1,$p,['action'=>'invite','email'=>'user2@example.invalid','role'=>'reader']);
$invite=$db->query('SELECT id FROM project_invites')->fetchColumn();
$accept=['action'=>'accept','target'=>$invite,'code'=>$_SESSION['invite_code']];
expectDeny(fn()=>projectManage($db,3,0,$accept));
expectDeny(fn()=>projectManage($db,2,0,['code'=>'wrong']+$accept));
projectManage($db,2,0,$accept);
projectAssert(projectResolve($db,2,$p)['role']==='reader');
expectDeny(fn()=>projectManage($db,2,$p,['name'=>'Team']+$rename));
expectDeny(fn()=>projectResolve($db,2,$p,true));
expectDeny(fn()=>projectResolve($db,2,$b));
projectManage($db,1,$p,['action'=>'role','target'=>2,'role'=>'editor']);
projectAssert(projectResolve($db,2,$p,true)['role']==='editor');
expectDeny(fn()=>projectManage($db,2,$p,['action'=>'invite','email'=>'guest@example.invalid']));
expectDeny(fn()=>projectManage($db,2,$p,['name'=>'Team']+$rename));
projectManage($db,1,$p,['action'=>'role','target'=>2,'role'=>'admin']);
projectManage($db,2,$p,['name'=>'Team']+$rename);
projectAssert(projectList($db,1)[$p]['name']==='Team');
echo "PASS personal and shared rename\n";
projectManage($db,2,$p,['action'=>'invite','email'=>'guest@example.invalid']);
expectDeny(fn()=>projectManage($db,2,$p,['action'=>'remove','target'=>1]));
projectAssert((int)$db->query('SELECT is_admin FROM users WHERE id=2')->fetchColumn()===0);
projectManage($db,1,$p,['action'=>'remove','target'=>2]);
$rename=['action'=>'rename','name'=>'Мой дом'];
projectManage($db,1,0,$rename);
projectAssert(projectList($db,1)[0]['name']==='Мой дом');
projectAssert(projectList($db,2)[0]['name']==='Личный проект');
expectDeny(fn()=>projectManage($db,1,$p,$rename));
expectDeny(fn()=>projectManage($db,1,0,['name'=>'Blue']+$rename));
expectDeny(fn()=>projectManage($db,1,0,['name'=>'   ']+$rename));
expectDeny(fn()=>projectManage($db,1,$p,['name'=>str_repeat('x',81)]+$rename));
expectDeny(fn()=>projectResolve($db,2,$p));
projectManage($db,1,$p,['action'=>'invite','email'=>'user3@example.invalid','role'=>'reader']);
$db->beginTransaction();
expectDeny(fn()=>projectEnroll($db,2,$_SESSION['invite_code']));
projectEnroll($db,3,$_SESSION['invite_code']);
expectDeny(fn()=>projectEnroll($db,3,$_SESSION['invite_code']));
$db->commit();
echo "PASS project roles, verified invites, cross-tenant isolation, removal\n";
$db->exec("INSERT INTO vms (id,user_id,vm_id,node_id,hostname,cpu,ram,disk,storage,status) VALUES (1,1,109,1,'project-test',1,512,5,'ssd','running')");
$db->exec("INSERT INTO private_networks (id,user_id,node_id,name,subnet,bridge,marker,state) VALUES(3,1,1,'LAN','10.42.0.0/24','vmbr111111111',REPEAT('a',32),'ready')");
$db->exec("INSERT INTO private_network_members(network_id,vm_record_id,slot,mac,state) VALUES (3,1,'net1','02:11:22:33:44:55','ready')");
$move=['action'=>'transfer','target'=>$p,'resources'=>['vm:1']];
expectDeny(fn()=>projectManage($db,1,0,$move));
$move['resources'][]='net:3';
expectDeny(fn()=>projectManage($db,2,0,$move));
projectManage($db,1,0,$move);
projectAssert(count(projectInventory($db,1,$p))===2);
projectAssert(!projectInventory($db,1,0));
projectAssert((int)$db->query('SELECT user_id FROM vms WHERE id=1')->fetchColumn()===1);
$move['target']=0;
projectManage($db,1,$p,$move);
projectAssert(count(projectInventory($db,1,0))===2);
echo "PASS linked transfer, unchanged payer, reverse transfer\n";
