<?php
require __DIR__.'/../includes/l3vpn.php';
$dsn=getenv('HOMEVLAD_TEST_MYSQL_DSN');
if (!$dsn || str_contains($dsn,'dbname=')) { fwrite(STDERR,"Set isolated HOMEVLAD_TEST_MYSQL_DSN without dbname\n"); exit(2); }
$p=new PDO($dsn,getenv('HOMEVLAD_TEST_MYSQL_USER'),getenv('HOMEVLAD_TEST_MYSQL_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$schema='homevlad_private_qa_'.bin2hex(random_bytes(8)); $p->exec("CREATE DATABASE `$schema` CHARACTER SET utf8mb4");
try {
    $p->exec("USE `$schema`");
    $p->exec('CREATE TABLE proxmox_nodes(id INT PRIMARY KEY)');
    $p->exec('INSERT INTO proxmox_nodes VALUES(2)');
    $p->exec("USE `$schema`"); $sql=file_get_contents(__DIR__.'/../install/private-networks.sql'); $p->exec($sql);
    $p->exec("INSERT INTO private_networks(user_id,node_id,name,subnet,bridge,marker) VALUES(1,2,'Тест 🖧','10.1.0.0/24','vmbr123456789','aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa')");
    $p->exec("INSERT INTO private_network_members VALUES(1,10,'net1','02:AA:BB:CC:DD:EE','ready')");
    $p->exec($sql);
    $p->exec('ALTER TABLE private_networks DROP COLUMN nat_enabled,DROP COLUMN dhcp_enabled,DROP COLUMN services_state');
    if(privateNetworkServicesSchema($p)['ready'])throw new RuntimeException('Missing service migration not detected');
    privateNetworkServicesSchema($p,true);
    if(privateNetworkServicesSchema($p,true)['changed'] || (int)$p->query('SELECT nat_enabled+dhcp_enabled FROM private_networks')->fetchColumn()!==0)throw new RuntimeException('Migration not idempotent or enabled existing networks');
    if ((int)$p->query('SELECT COUNT(*) FROM private_networks')->fetchColumn()!==1 || $p->query('SELECT state FROM private_network_members')->fetchColumn()!=='ready') throw new RuntimeException('Migration not idempotent');
    $blocked=false; try { $p->exec("INSERT INTO private_network_members VALUES(1,11,'net1','02:AA:BB:CC:DD:EE','ready')"); } catch (PDOException $e) { $blocked=true; }
    if (!$blocked) throw new RuntimeException('Duplicate MAC allowed');
    $p->exec('DROP TABLE l3vpn_history, l3vpn_nodes, l3vpn_networks');
    $p->exec('ALTER TABLE private_networks DROP COLUMN transport_port');
    if (l3vpnReady($p)) throw new RuntimeException('Legacy schema reported ready');
    l3vpnMigrate($p);
    l3vpnMigrate($p);
    $p->exec('CREATE TABLE users(id INT PRIMARY KEY) ENGINE=InnoDB');
    $p->exec('CREATE TABLE vms(id INT PRIMARY KEY,user_id INT NOT NULL)');
    foreach (['20261216_projects','20261216_rename_projects'] as $migration) {
        $sql=file_get_contents(__DIR__.'/../migrations/'.$migration.'.sql');
        $p->exec($sql);
        $p->exec($sql);
    }
    require_once __DIR__.'/../includes/l3vpn_jobs.php';
    $p->exec("INSERT INTO l3vpn_jobs(user_id,payload,active_key) VALUES(1,'[0,[1,2],\"Example\",\"10.0.0.0/24\"]','same')");
    $job=$p->lastInsertId();
    $p->exec("INSERT INTO l3vpn_jobs(user_id,payload,active_key) VALUES(1,'[]','same') ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)");
    if($job!==$p->lastInsertId()||vpnJobList($p,2)||count(vpnJobList($p,1))!==1)throw new RuntimeException('Queue deduplication or ownership failed');
    if($p->query('SELECT l3vpn_bridge FROM proxmox_nodes WHERE id=2')->fetchColumn()!==null)throw new RuntimeException('Migration unexpectedly selected an external bridge');
    if (!l3vpnReady($p) || (int)$p->query('SELECT COUNT(*) FROM private_networks WHERE transport_port IS NULL')->fetchColumn()!==1 ||
        $p->query('SELECT state FROM private_network_members')->fetchColumn()!=='ready') {
        throw new RuntimeException('L3VPN migration did not retain existing data');
    }
    echo "PASS MariaDB legacy L3VPN migration and second run\n";
    echo "PASS MariaDB schema, Unicode, retained state, idempotence and unique MAC reservations\n";
} finally { $p->exec("DROP DATABASE `$schema`"); }
