<?php
require __DIR__.'/../includes/admin_guest_import.php'; require __DIR__.'/../includes/node_setup_schema.php';
require __DIR__.'/../includes/proxmox_functions.php';
$dsn=getenv('HOMEVLAD_TEST_MYSQL_DSN');
if (!$dsn || str_contains($dsn,'dbname=')) exit(2);
$p=new PDO($dsn,getenv('HOMEVLAD_TEST_MYSQL_USER'),getenv('HOMEVLAD_TEST_MYSQL_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$schema='homevlad_admin_qa_'.bin2hex(random_bytes(8)); $p->exec("CREATE DATABASE `$schema` CHARACTER SET utf8mb4");
$locks=sys_get_temp_dir().'/homevlad-import-'.bin2hex(random_bytes(6)); mkdir($locks,0700); putenv('PROXMOX_GUEST_LOCK_DIR='.$locks);
try {
    $p->exec("USE `$schema`");
    $p->exec("CREATE TABLE users(id INT PRIMARY KEY,is_admin INT,is_active INT); INSERT INTO users VALUES(1,1,1),(2,0,1)");
    $p->exec("CREATE TABLE proxmox_nodes(id INT PRIMARY KEY,is_active INT,node_name VARCHAR(50)); INSERT INTO proxmox_nodes VALUES(1,1,'node1')");
    $p->exec("CREATE TABLE vms_admin(id INT PRIMARY KEY,node_id INT,vm_id INT,hostname VARCHAR(100),cpu INT,ram INT,disk INT,network VARCHAR(50),storage VARCHAR(100)); INSERT INTO vms_admin VALUES(1,1,100,'test',1,1024,20,'vmbr0','local-lvm'),(2,1,101,'other',1,1024,20,'vmbr0','local-lvm')");
    $p->exec('CREATE TABLE tariffs(id INT AUTO_INCREMENT PRIMARY KEY,name VARCHAR(100),cpu INT,ram INT,disk INT,price DECIMAL(10,2),is_active INT,is_custom INT,vm_type VARCHAR(10))');
    $p->exec('CREATE TABLE vms(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,vm_id INT,node_id INT,tariff_id INT,hostname VARCHAR(100),cpu INT,ram INT,disk INT,network VARCHAR(50),storage VARCHAR(100),status VARCHAR(20),vm_type VARCHAR(10),is_custom INT)');
    if (nodeSetupSchema($p)['ready']) throw new RuntimeException('Missing schema not detected');
    nodeSetupSchema($p,true); if (nodeSetupSchema($p,true)['changed']) throw new RuntimeException('Migration not idempotent');
    if ($p->query('SELECT setup_state FROM proxmox_nodes')->fetchColumn()!=='pending') throw new RuntimeException('New node ready without setup');
    $calls=[];
    $factory=static function($node)use(&$calls){return new class($calls){public function __construct(private array &$calls){} public function request($method,$path){$this->calls[]=[$method,$path];if($method!=='GET')throw new RuntimeException('Import mutated hypervisor');return str_ends_with($path,'/config')?['cores'=>2,'sockets'=>2,'memory'=>4096,'name'=>'Imported']:['status'=>'running'];}};};
    $id=addAdministrativeGuestToCabinet($p,1,1,$factory);
    if ($id!==addAdministrativeGuestToCabinet($p,1,1,$factory)) throw new RuntimeException('Duplicate import');
    $vm=$p->query('SELECT * FROM vms')->fetch(PDO::FETCH_ASSOC);
    if ((int)$vm['cpu']!==4 || (int)$vm['ram']!==4096 || !$vm['admin_managed'] || (int)$vm['source_admin_vm_id']!==1) throw new RuntimeException('Import metadata wrong');
    if ((float)$p->query('SELECT price FROM tariffs')->fetchColumn()!==0.0 || (int)$p->query('SELECT COUNT(*) FROM vms_admin')->fetchColumn()!==2) throw new RuntimeException('Source registration or non-billable tariff changed');
    $blocked=false;try{assertGuestCanBeDeleted($vm);}catch(DomainException $e){$blocked=true;}if(!$blocked)throw new RuntimeException('Managed deletion allowed');
    $p->exec("ALTER TABLE proxmox_nodes ADD hostname VARCHAR(100) DEFAULT 'fixture.invalid',ADD username VARCHAR(100) DEFAULT 'fixture@pve!test',ADD password VARCHAR(100) DEFAULT 'fixture-secret',ADD api_port INT DEFAULT 8006");
    $service=new ProxmoxAPI('fixture.invalid','fixture@pve!test','fixture-secret',22,'node1',1,$p);
    $delete=$service->deleteVm(100,'qemu');
    if (($delete['status']??'')!=='error' || !str_contains($delete['message'],'Административную ВМ')) throw new RuntimeException('Production guest deletion route reached hypervisor');
    removeAdministrativeGuestRegistration($p,1); $vm=$p->query('SELECT * FROM vms')->fetch(PDO::FETCH_ASSOC);
    $blocked=false;try{assertGuestCanBeDeleted($vm);}catch(DomainException $e){$blocked=true;}if(!$blocked)throw new RuntimeException('Protection lost after unlinking source');
    $blocked=false;try{addAdministrativeGuestToCabinet($p,2,2,$factory);}catch(DomainException $e){$blocked=true;}if(!$blocked)throw new RuntimeException('Nonadministrator import allowed');
    $p->exec("INSERT INTO vms(user_id,node_id,vm_id,admin_managed) VALUES(2,1,101,0)");
    $blocked=false;try{addAdministrativeGuestToCabinet($p,2,1,$factory);}catch(DomainException $e){$blocked=true;}if(!$blocked)throw new RuntimeException('Existing customer guest taken over');
    echo "PASS migration defaults/idempotence, read-only hypervisor import, duplicate prevention, ownership, no billing, retained source and durable deletion protection\n";
} finally {
    $p->exec("DROP DATABASE `$schema`"); foreach(glob($locks.'/*')as$file)unlink($file);rmdir($locks);
}
