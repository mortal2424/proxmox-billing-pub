<?php
require __DIR__.'/../includes/node_resource_capacity.php';
function capacityCheck(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
function capacityReject(callable $operation,string $message):void{try{$operation();}catch(RuntimeException|DomainException $error){return;}throw new RuntimeException($message);}
$status=['cpuinfo'=>['cpus'=>8],'memory'=>['total'=>16*1048576*1024,'free'=>12*1048576*1024]];
$inventory=['qemu'=>[['vmid'=>100,'status'=>'stopped'],['vmid'=>900,'template'=>1]],'lxc'=>[['vmid'=>101,'status'=>'running']]];
$configs=['qemu:100'=>['cores'=>2,'sockets'=>2,'vcpus'=>1,'memory'=>4096,'balloon'=>512],'lxc:101'=>['cores'=>2,'memory'=>2048]];
$reads=[];$read=static function($type,$id)use(&$reads,&$configs){$reads[]="$type:$id";return $configs["$type:$id"]??null;};
$budget=nodeResourceCapacityBudget($status,$inventory,$read);
capacityCheck($budget['allocated_cpu']===6 && $budget['allocated_memory']===6144*1048576,'Stopped guests, sockets or balloon accounting incorrect');
capacityCheck($reads===['qemu:100','lxc:101'],'Template was included or inventory was not read');
capacityCheck(nodeResourceCapacityFits($budget,2,10240),'Exact CPU/RAM fit rejected');
capacityCheck(!nodeResourceCapacityFits($budget,3,1),'CPU overflow admitted');
capacityCheck(!nodeResourceCapacityFits($budget,1,10241),'RAM overflow admitted');
$full=nodeResourceCapacityBudget($status,['qemu'=>[['vmid'=>1]],'lxc'=>[]],static fn()=>['cores'=>8,'memory'=>1024]);
capacityCheck(!nodeResourceCapacityFits($full,1,1),'Exhausted CPU admitted');
$full=nodeResourceCapacityBudget($status,['qemu'=>[['vmid'=>1]],'lxc'=>[]],static fn()=>['cores'=>1,'memory'=>16384]);
capacityCheck(!nodeResourceCapacityFits($full,1,1),'Exhausted RAM admitted');
$low=$status;$low['memory']['free']=1024*1048576;
capacityCheck(!nodeResourceCapacityFits(nodeResourceCapacityBudget($low,$inventory,$read),1,2048),'Current free RAM ignored');
$unbounded=nodeResourceCapacityBudget($status,['qemu'=>[],'lxc'=>[['vmid'=>1]]],static fn()=>['memory'=>1024]);
capacityCheck(!nodeResourceCapacityFits($unbounded,1,1),'Unbounded LXC CPU ignored');
capacityCheck(nodeCapacityMemoryMiB('current=1024,max=4096')===4096,'Maximum memory format ignored');
capacityReject(static fn()=>nodeCapacityMemoryMiB('current=1024,unknown=1'),'Unknown memory format accepted');
capacityReject(static fn()=>nodeResourceCapacityBudget($status,['qemu'=>[['vmid'=>1]],'lxc'=>[]],static fn()=>null),'Missing configuration accepted');
capacityReject(static fn()=>nodeResourceCapacityBudget($status,['qemu'=>null,'lxc'=>[]],$read),'Missing inventory accepted');
capacityReject(static fn()=>nodeResourceCapacityBudget($status,['qemu'=>[['vmid'=>1],['vmid'=>1]],'lxc'=>[]],static fn()=>['cores'=>1,'memory'=>1]),'Duplicate guest accepted');
$calls=0;$offline=static function()use(&$calls){$calls++;throw new RuntimeException('API offline');};
assertNodeResourceCapacity(['enforce_resource_capacity'=>0],$offline,2,4096);capacityCheck($calls===0,'Disabled setting contacted API');
capacityReject(static fn()=>assertNodeResourceCapacity(['enforce_resource_capacity'=>1,'node_name'=>'node1'],$offline,2,4096),'API error admitted strict placement');
// A fresh creation-time snapshot rejects capacity consumed after the planner's initial selection.
$fresh=['cpuinfo'=>['cpus'=>6],'memory'=>$status['memory']];
$request=static function($method,$path)use($fresh,$inventory,$configs){if(str_ends_with($path,'/status'))return $fresh;if(str_ends_with($path,'/qemu'))return $inventory['qemu'];if(str_ends_with($path,'/lxc'))return $inventory['lxc'];preg_match('~/(qemu|lxc)/(\d+)/config$~',$path,$m);return $configs[$m[1].':'.$m[2]];};
capacityReject(static fn()=>assertNodeResourceCapacity(['enforce_resource_capacity'=>1,'node_name'=>'node1'],$request,1,1024),'Creation-time capacity change ignored');
echo "PASS CPU and RAM boundaries, stopped guests, sockets/hotplug/balloon accounting, templates, unlimited containers, malformed/API failure handling, disabled default and fresh admission check\n";

if (DIRECTORY_SEPARATOR === '/') {
    $directory=sys_get_temp_dir().'/homevlad-capacity-'.bin2hex(random_bytes(8));
    mkdir($directory,0700);putenv('PROXMOX_GUEST_LOCK_DIR='.$directory);
    try {
        $db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $db->exec("CREATE TABLE proxmox_nodes(id INTEGER PRIMARY KEY,node_name TEXT,enforce_resource_capacity INT DEFAULT 0)");
        $db->exec("INSERT INTO proxmox_nodes VALUES(1,'fixture',0)");
        $created=0;$never=static function(){throw new RuntimeException('Disabled policy queried inventory');};
        withNodeResourceCapacity($db,1,'fixture',$never,1,1024,static function()use(&$created){$created++;});
        capacityCheck($created===1,'Disabled policy blocked creation');
        $db->exec('UPDATE proxmox_nodes SET enforce_resource_capacity=1 WHERE id=1');
        $occupied=false;
        $live=static function($method,$path)use(&$occupied){
            if(str_ends_with($path,'/status'))return ['cpuinfo'=>['cpus'=>2],'memory'=>['total'=>4096*1048576,'free'=>4096*1048576]];
            if(str_ends_with($path,'/lxc'))return [];
            if(str_ends_with($path,'/qemu'))return $occupied?[['vmid'=>100]]:[];
            return ['cores'=>2,'sockets'=>1,'memory'=>1024];
        };
        withNodeResourceCapacity($db,1,'fixture',$live,2,1024,static function()use($db,$live,&$occupied,&$created){
            capacityReject(static fn()=>withNodeResourceCapacity($db,1,'fixture',$live,1,1024,static function(){throw new LogicException('Concurrent creation entered locked node');}),'Concurrent creation acquired the same node');
            $occupied=true;$created++;
        });
        capacityReject(static fn()=>withNodeResourceCapacity($db,1,'fixture',$live,1,1024,static function(){throw new LogicException('Overcommitted creation executed');}),'Later order did not recheck occupied CPU');
        capacityCheck($created===2,'Creation side-effect count incorrect');
        echo "PASS creation admission, fresh per-node policy, node serialization and capacity consumed by prior order\n";
    } finally {
        foreach(glob($directory.'/*') as $path)unlink($path);rmdir($directory);putenv('PROXMOX_GUEST_LOCK_DIR');
    }
} else echo "SKIP POSIX node-lock integration on Windows; checked in Linux CI\n";
