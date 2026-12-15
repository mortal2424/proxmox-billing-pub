<?php
require __DIR__.'/../includes/zone_placement.php';
final class CapacityFixtureApi extends ProxmoxAPI {
    public function __construct(private array $fixture, public array &$calls){}
    public function request($method,$path,array $parameters=[]){$this->calls[]=$path;if(str_ends_with($path,'/status'))return $this->fixture['status'];if(str_ends_with($path,'/qemu'))return [['vmid'=>100,'status'=>'stopped']];if(str_ends_with($path,'/lxc'))return [];if(str_ends_with($path,'/config'))return $this->fixture['config'];if(str_ends_with($path,'/network'))return [['iface'=>'vmbr0','type'=>'bridge','active'=>1],['iface'=>'vmbr123456789','type'=>'bridge','active'=>1]];if(str_ends_with($path,'/storage'))return [['storage'=>'local-lvm','active'=>1,'enabled'=>1,'content'=>'images,rootdir','avail'=>100*1073741824,'total'=>200*1073741824]];throw new RuntimeException('Unexpected fixture request');}
}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE proxmox_clusters(id INT,is_active INT,maintenance_mode INT,max_vms_per_node INT,load_balancing_threshold INT)');
$db->exec('INSERT INTO proxmox_clusters VALUES(1,1,0,50,95)');
$db->exec('CREATE TABLE proxmox_nodes(id INT,cluster_id INT,node_name TEXT,is_active INT,available_for_users INT,enforce_resource_capacity INT)');
$db->exec('CREATE TABLE node_placement_pools(node_id INT,kind TEXT,pool_name TEXT,resource TEXT,display_name TEXT)');
for($id=1;$id<=3;$id++){$db->exec("INSERT INTO proxmox_nodes VALUES($id,1,'node$id',1,1,1)");$db->exec("INSERT INTO node_placement_pools VALUES($id,'network','net','vmbr0',''),($id,'storage','disk','local-lvm','')");}
$base=['cpuinfo'=>['cpus'=>8],'memory'=>['total'=>16*1073741824,'used'=>1073741824,'free'=>15*1073741824]];
$fixtures=[1=>['status'=>$base+['cpu'=>0.01],'config'=>['cores'=>8,'memory'=>1024]],2=>['status'=>$base+['cpu'=>0.02],'config'=>['cores'=>1,'memory'=>15360]],3=>['status'=>$base+['cpu'=>0.03],'config'=>['cores'=>1,'memory'=>1024]]];
$calls=[];$factory=static function($node)use(&$fixtures,&$calls){return new CapacityFixtureApi($fixtures[$node['id']],$calls);};
$pick=choosePlacement($db,1,'qemu','net','disk','',2,2048,20,false,'',$factory);
if($pick['node']['id']!==3)throw new RuntimeException('Planner did not skip CPU-full and RAM-full nodes');
$pinned=choosePlacement($db,1,'qemu','net','disk','',2,2048,20,false,'',$factory,3);
if((int)$pinned['node']['id']!==3)throw new RuntimeException('Pinned node ignored');
$denied=false;
try { choosePlacement($db,1,'qemu','net','disk','',2,2048,20,false,'',$factory,1); }
catch (RuntimeException $e) { $denied=true; }
if(!$denied)throw new RuntimeException('Private network placement escaped its full host');
$primary=choosePlacement($db,1,'qemu','private:42','disk','',2,2048,20,false,'',$factory,3,'vmbr123456789');
if ((int)$primary['node']['id']!==3 || $primary['network']!=='vmbr123456789')throw new RuntimeException('Private primary network needs an external network pool or wrong host selected');
$db->exec('UPDATE proxmox_nodes SET enforce_resource_capacity=0 WHERE id=1');
$calls=[];$pick=choosePlacement($db,1,'lxc','net','disk','',2,2048,20,false,'',$factory);
if($pick['node']['id']!==1)throw new RuntimeException('Disabled policy changed placement');
if(!in_array('/nodes/node2/qemu/100/config',$calls,true))throw new RuntimeException('Fixture did not record planner reads');
if(in_array('/nodes/node1/qemu/100/config',$calls,true))throw new RuntimeException('Disabled node queried allocation config');
$db->exec('UPDATE proxmox_nodes SET enforce_resource_capacity=1 WHERE id=1');
$fixtures[3]['config']['memory']=16384;$factory=static function($node)use(&$fixtures,&$calls){return new CapacityFixtureApi($fixtures[$node['id']],$calls);};
try{choosePlacement($db,1,'qemu','net','disk','',2,2048,20,false,'',$factory);throw new LogicException('No-capacity zone admitted');}catch(RuntimeException $error){}
echo "PASS complete planner rejects CPU-full/RAM-full nodes, selects another host, preserves opt-out for LXC and rejects exhausted zone\n";
