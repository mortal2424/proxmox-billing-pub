<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/haproxy_runtime.php';

function rtAssert($ok):void { if (!$ok) throw new LogicException('Assertion failed at '.debug_backtrace()[0]['line']); }
function rtReject($call):void {
    try { $call(); } catch (DomainException $e) { return; }
    throw new LogicException('Expected domain rejection');
}
rtAssert(lbCents('1,75')===175 && lbCents('0.010000')===1);
rtReject(fn()=>lbCents('2.123'));
rtReject(fn()=>lbCents('-1'));
rtReject(fn()=>lbOwnedVm(['vmid'=>117,'template_vmid'=>980021,'marker'=>str_repeat('a',32)],['name'=>'foreign']));
rtReject(fn()=>lbTemplate(['template'=>1,'name'=>'hv-haproxy-template-v1','description'=>'HomeVlad HAProxy template v1','agent'=>1,'scsi0'=>'vol','net0'=>'vmbr0']));
echo "PASS price precision and VM ownership\n";
if (($argv[1]??'')!=='--db') exit;
require_once __DIR__.'/../includes/db.php';
set_exception_handler(function($e){fwrite(STDERR,$e->getMessage().' '.basename($e->getFile()).':'.$e->getLine().PHP_EOL);exit(1);});
$db=(new Database())->getConnection();
foreach(['users','managed_service_charges','managed_instances','transactions','vms','vms_admin','private_network_members'] as $table) {
    $ddl=$db->query("SHOW CREATE TABLE `$table`")->fetchColumn(1);
    $ddl=preg_replace('/,\s*CONSTRAINT [^\n]+FOREIGN KEY[^,\n]+/','',$ddl);
    if (!str_starts_with($ddl,'CREATE TABLE ')) throw new LogicException('Unexpected schema');
    $db->exec('CREATE TEMPORARY TABLE '.substr($ddl,13));
}
$db->exec("INSERT INTO users(id,email,phone,first_name,last_name,password_hash,is_active,balance,bonus_balance)
    VALUES(1,'lb@example.invalid','','test','test','!',1,10,0.65)");
$db->exec("INSERT INTO managed_instances(id,service_id,user_id,project_id,actor_id,node_id,network_id,address,marker,template_vmid,spec,vcpu,ram_mib,disk_gib,hourly_cents,state)
    VALUES(1,9,1,0,1,1,4,'10.42.0.251',REPEAT('a',32),980021,'{}',1,1024,10,175,'requested')");
$db->exec("SET SESSION sql_mode=''");
$db->exec("INSERT INTO vms_admin(vm_id,node_id) VALUES(115,1)");
$api=new class {
    public int $clones=0;
    public array $cfg=[];
    public string $state='stopped';
    public function request($method,$path,$params=[]) {
        if ($path==='/cluster/resources') return [['vmid'=>116]];
        if ($path==='/cluster/nextid') return $params['vmid']??115;
        if (str_ends_with($path,'/980021/config')) return ['template'=>1,'name'=>'hv-haproxy-template-v1','description'=>'HomeVlad HAProxy template v1','scsi0'=>'vol','agent'=>1];
        if (str_ends_with($path,'/status/current')) return ['status'=>$this->state];
        if (str_ends_with($path,'/config')) return $this->cfg;
        throw new LogicException($path);
    }
    public function requestAndWait($method,$path,$args=[],$timeout=0) {
        if (str_ends_with($path,'/clone')) {
            $this->clones++;
            rtAssert($args['newid']===117 && $args['full']===1);
            $this->cfg=['description'=>$args['description'],'name'=>$args['name'],'digest'=>'x','scsi0'=>'vol,size=3G'];
        } elseif (str_ends_with($path,'/config')) $this->cfg+=$args;
        elseif (str_ends_with($path,'/resize')) {rtAssert($args['size']==='10G');$this->cfg['scsi0']='vol,size=10G';}
        elseif (str_ends_with($path,'/start')) $this->state='running';
        elseif (str_ends_with($path,'/stop')) $this->state='stopped';
        else throw new LogicException($path);
    }
};
$node=['node_name'=>'qa'];
$net=['id'=>4,'bridge'=>'vmbr123456789','subnet'=>'10.42.0.0/24'];
$artifact=['instance'=>['storage'=>'test'],'targets'=>[1=>['ip'=>'10.42.0.10']]];
$vm=$db->query('SELECT * FROM managed_instances')->fetch();
lbProvision($db,$node,$vm,$api,$artifact,$net,static fn($node,$vm,$data)=>$data['address']==='10.42.0.251'?'conflict':'active');
$vm=$db->query('SELECT * FROM managed_instances')->fetch();
rtAssert($vm['state']==='active' && $vm['address']==='10.42.0.252' && $api->clones===1);
rtAssert(str_contains($api->cfg['net0'],'bridge=vmbr123456789') && !isset($api->cfg['net1']));
rtAssert((int)$db->query('SELECT COUNT(*) FROM vms')->fetchColumn()===0);
rtAssert(lbPay($db,1,time()) && lbPay($db,1,time()));
rtAssert((int)$db->query('SELECT COUNT(*) FROM managed_service_charges')->fetchColumn()===1);
rtAssert((float)$db->query('SELECT SUM(amount) FROM transactions')->fetchColumn()===1.75);
rtAssert((float)$db->query('SELECT balance+bonus_balance FROM users')->fetchColumn()===8.9);
rtAssert(lbPay($db,1,(int)$vm['paid_until']));
rtAssert((int)$db->query('SELECT SUM(cents) FROM managed_service_charges')->fetchColumn()===350);
$db->exec('UPDATE users SET balance=0');
rtAssert(!lbPay($db,1,(int)$vm['paid_until']+3600));
rtAssert($db->query('SELECT state FROM managed_instances')->fetchColumn()==='stopping');
rtAssert((int)$db->query('SELECT SUM(cents) FROM managed_service_charges')->fetchColumn()===350);
lbStop($api,'/nodes/qa/qemu/117',$vm);
rtAssert($api->state==='stopped');
echo "PASS clone, IP conflict, activation, deduplication, hourly renewal and insufficient balance\n";
