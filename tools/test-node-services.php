<?php
if(PHP_SAPI!=='cli') exit;
require_once __DIR__.'/../includes/node_service_cleanup.php';
function expectProfile(bool $value){if(!$value)throw new LogicException('Unexpected profile state');}
$node=['id'=>1,'node_name'=>'n1','hostname'=>'host.test','api_port'=>8006,'ssh_port'=>22,'username'=>'u','setup_state'=>'ready','service_profile'=>null,'setup_at'=>'2026-01-01'];
$fields=['service_revision'=>nodeProfileRevision($node),'node_services'=>['dns'=>'1','mysql'=>'1']];
$chosen=nodeProfileInput($node,$fields);
expectProfile($chosen===['dns','mysql']);
try{nodeProfileInput($node,[]);throw new LogicException('missing revision accepted');}catch(DomainException $e){}
try{nodeTemplateGuard(['template'=>1,'scsi0'=>'disk:base-980021-disk-0','protection'=>1],'haproxy',980021,['disk']);throw new LogicException('protected template accepted');}catch(RuntimeException $e){}
echo "PASS selection and guard\n";
if(!in_array('--db',$argv,true))exit;
require_once __DIR__.'/../includes/db.php';
set_exception_handler(function($e){fwrite(STDERR,$e->getMessage().' '.basename($e->getFile()).':'.$e->getLine().PHP_EOL);exit(1);});
$db=(new Database())->getConnection();
$db->exec("SET SESSION sql_mode=''");
foreach(['proxmox_nodes','node_service_cleanup','managed_database_templates','database_image_jobs','vms','vms_admin','managed_instances','managed_services'] as $table)
{
    $ddl=$db->query("SHOW CREATE TABLE `$table`")->fetchColumn(1);
    $ddl=preg_replace('/,\s*CONSTRAINT [^\n]+FOREIGN KEY[^,\n]+/','',$ddl);
    $db->exec('CREATE TEMPORARY TABLE '.substr($ddl,13));
}
$db->exec("INSERT INTO proxmox_nodes(id,node_name,hostname,username,password,cluster_id,setup_state,setup_at) VALUES(1,'n1','host.test','u','fake',1,'ready',NOW())");
$db->beginTransaction();
nodeApplyProfile($db,$node,$chosen);
$db->commit();
expectProfile(nodeFamilies(nodeProfileRow($db,1))===$chosen);
expectProfile((int)$db->query('SELECT COUNT(*) FROM node_service_cleanup')->fetchColumn()===2);
try{nodeRequireFamily($db,1,'pgsql');throw new LogicException('disabled database accepted');}catch(DomainException $e){}
$db->exec("INSERT INTO managed_services(id,user_id,project_id,kind,name,plan_id,spec,changed_by) VALUES(1,1,1,'database','fixture',1,'{}',1)");
$db->exec("INSERT INTO managed_instances(service_id,user_id,project_id,actor_id,node_id,network_id,address,marker,template_vmid,spec,vcpu,ram_mib,disk_gib,hourly_cents,state)
VALUES(1,1,1,1,1,4,'10.42.0.251',REPEAT('a',32),980101,JSON_OBJECT('engine','pgsql'),1,1024,10,175,'paused')");
expectProfile(nodeFamilyBusy($db,1,'pgsql') && !nodeFamilyBusy($db,1,'mysql'));
nodeCleanFamily($db,['node_id'=>1,'family'=>'pgsql']);
expectProfile($db->query("SELECT state FROM node_service_cleanup WHERE family='pgsql'")->fetchColumn()==='busy');
$db->exec('DELETE FROM managed_instances WHERE id=1');
expectProfile(!nodeFamilyBusy($db,1,'pgsql'));
require_once __DIR__.'/../includes/managed_database.php';
$client=new class {
    public array $deleted=[];
    function request($method,$path,$args=[]){
        return match($path){
            '/nodes/n1/storage'=>[['storage'=>'fast','active'=>1,'shared'=>0,'type'=>'lvmthin']],
            '/nodes/n1/qemu'=>[['vmid'=>980101,'name'=>'hv-db-pgsql-v1','template'=>1,'status'=>'stopped'],
                ['vmid'=>980102,'name'=>'hv-db-mysql-v1','template'=>1,'status'=>'stopped']],
            '/nodes/n1/qemu/980101/config'=>['name'=>'hv-db-pgsql-v1','template'=>1,'agent'=>1,'scsi0'=>'fast:base-980101-disk-0','description'=>'HomeVlad DB pgsql v1'],
            '/cluster/nextid'=>980101,
        };
    }
    function requestAndWait($method,$path,...$args){$this->deleted[]=[$method,$path];}
};
nodeCleanFamily($db,['node_id'=>1,'family'=>'pgsql'],fn()=>$client);
expectProfile($client->deleted===[['DELETE','/nodes/n1/qemu/980101']]);
expectProfile((int)$db->query("SELECT count(*) FROM node_service_cleanup WHERE family='pgsql'")->fetchColumn()===0);
echo "PASS closure, existing guest drain, engine isolation and release\n";

$profile=nodeProfileRow($db,1);
nodeApplyProfile($db,$profile,['dns','mysql','objects','shares']);
$job=$db->query("SELECT * FROM database_image_jobs WHERE engine='storage'")->fetch(PDO::FETCH_ASSOC);
expectProfile($job['desired']==='v1' && $job['state']==='queued');
try{storageBinding($db,1);throw new LogicException('uninstalled image accepted');}catch(DomainException $e){}
$db->exec("UPDATE database_image_jobs SET installed='v1',installed_vmid=980188,state='ready' WHERE engine='storage'");
expectProfile((int)storageBinding($db,1)['template_vmid']===980188);
nodeApplyProfile($db,nodeProfileRow($db,1),['dns','mysql','shares']);
nodeCleanFamily($db,['node_id'=>1,'family'=>'objects'],fn()=>throw new LogicException('shared template removal'));
expectProfile((int)storageBinding($db,1)['template_vmid']===980188);
echo "PASS storage install, non-default VMID and shared template retention\n";
