<?php
require __DIR__.'/../includes/cli_only.php';
require __DIR__.'/../includes/load_balancer.php';
function lbCheck(bool $ok): void { if (!$ok) throw new LogicException('Service assertion failed'); }
function lbReject(callable $fn): void {
    try { $fn(); } catch (DomainException $e) {return;}
    throw new LogicException('Unexpected service permission');
}
$spec=['mode'=>'http','port'=>18080,'algorithm'=>'roundrobin','path'=>'/health'];
$servers=[1=>['ip'=>'127.0.0.1','port'=>18081,'weight'=>1],2=>['ip'=>'127.0.0.2','port'=>18082,'weight'=>1]];
if (($argv[1]??'')==='--fixture') {
    if (($argv[2]??'')==='tcp') $spec['mode']='tcp';
    echo str_replace('bind 0.0.0.0:', 'bind 127.0.0.1:',LoadBalancer::config($spec,$servers));
    exit;
}
lbReject(fn()=>LoadBalancer::config(['path'=>"/\nbind bad"]+$spec,$servers));
lbReject(fn()=>LoadBalancer::config(['algorithm'=>'bad']+$spec,$servers));
lbReject(fn()=>LoadBalancer::config(['port'=>65536]+$spec,$servers));
lbReject(fn()=>LoadBalancer::config($spec,[1=>$servers[1],2=>$servers[1]]));
$nic=['hwaddr'=>'02:00:11:22:33:44','inet'=>'10.42.0.4/24'];
lbCheck(LoadBalancer::address([$nic],$nic['hwaddr'],'10.42.0.0/24')==='10.42.0.4');
lbReject(fn()=>LoadBalancer::address([$nic],$nic['hwaddr'],'10.42.1.0/24'));
lbReject(fn()=>LoadBalancer::address([$nic],'02:00:00:00:00:00','10.42.0.0/24'));
echo "PASS HAProxy inputs and adapter selection\n";
if (($argv[1]??'')!=='--db') exit;
set_exception_handler(function(Throwable $e){fwrite(STDERR,$e->getMessage().' '.basename($e->getFile()).':'.$e->getLine().' '.json_encode(array_column($e->getTrace(),'line')).PHP_EOL);exit(1);});
register_shutdown_function(static function(){if ($e=error_get_last()) fwrite(STDERR,$e['message'].PHP_EOL);});
require_once __DIR__.'/../includes/db.php';
ini_set('display_errors','1');
$db=(new Database())->getConnection();
foreach(['managed_services','managed_service_jobs','managed_service_plans','project_events','users','project_members','cloud_projects','private_networks','private_network_members','vms','proxmox_clusters','proxmox_nodes'] as $table) {
    $ddl=$db->query("SHOW CREATE TABLE `$table`")->fetchColumn(1);
    $ddl=preg_replace('/,\s*CONSTRAINT [^\n]+FOREIGN KEY[^,\n]+/','',$ddl);
    if (!str_starts_with($ddl,'CREATE TABLE ')) throw new LogicException('Unexpected schema');
    $db->exec('CREATE TEMPORARY TABLE '.substr($ddl,13));
}
$db->exec("INSERT INTO users(id,email,phone,first_name,last_name,password_hash,is_active) VALUES (1,'owner@example.invalid','','a','b','!',1),(2,'read@example.invalid','','a','b','!',1);
INSERT INTO cloud_projects(id,name,owner_id) VALUES(1,'QA',1);
INSERT INTO project_members VALUES(1,2,'reader');
INSERT INTO managed_service_plans(id,kind,code,title,vcpu,ram_mib,disk_gib) VALUES(1,'load_balancer','test','test',1,1024,10)");
$db->exec("SET SESSION sql_mode=''");
$db->exec("INSERT INTO proxmox_clusters(id,name,is_active,maintenance_mode) VALUES(1,'zone',1,0);
INSERT INTO proxmox_nodes(id,cluster_id,node_name,is_active,available_for_users,setup_state) VALUES(1,1,'node',1,1,'ready');
INSERT INTO private_networks(id,user_id,project_id,node_id,name,subnet,state) VALUES(1,1,1,1,'net','10.42.0.0/24','ready');
INSERT INTO vms(id,user_id,project_id,node_id,vm_id,vm_type,status) VALUES(1,1,1,1,200,'qemu','running');
INSERT INTO private_network_members(network_id,vm_record_id,slot,mac,state) VALUES(1,1,'net1','02:00:11:22:33:44','ready')");
$lb=new LoadBalancer();
$input=$spec+['action'=>'save','name'=>'QA','network'=>1,'plan_id'=>1,'targets'=>[1=>['enabled'=>1,'port'=>80,'weight'=>1]]];
lbReject(fn()=>serviceChange($db,$lb,2,1,$input));
lbReject(fn()=>serviceChange($db,$lb,1,0,$input));
lbReject(fn()=>serviceChange($db,$lb,1,1,['targets'=>[3=>['enabled'=>1]]]+$input));
$id=serviceChange($db,$lb,1,1,$input);
$change=['id'=>$id,'revision'=>1]+$input;
serviceChange($db,$lb,1,1,$change);
lbReject(fn()=>serviceChange($db,$lb,1,1,$change));
lbCheck((int)$db->query('SELECT count(*) FROM managed_service_jobs')->fetchColumn()===1);
$fake=new class implements ManagedServiceProvider {
    public function kind():string {return 'load_balancer';}
    public function normalize(PDO $db,array $scope,array $input): array {return [];}
    public function prepare(PDO $db,array $scope,array $spec,array $plan): array {return ['fixture'=>true];}
};
lbCheck(serviceWork($db,['load_balancer'=>$fake]));
lbCheck(!serviceWork($db,['load_balancer'=>$fake]));
lbCheck($db->query('SELECT state FROM managed_services')->fetchColumn()==='prepared');
serviceChange($db,$lb,1,1,['revision'=>2]+$change);
$db->exec("UPDATE users SET is_active=0 WHERE id=1");
lbCheck(serviceWork($db,['load_balancer'=>$fake]));
lbCheck($db->query('SELECT state FROM managed_services')->fetchColumn()==='error');
echo "PASS roles, isolation, stale revision, single job and revoked access\n";
