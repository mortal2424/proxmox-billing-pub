<?php
require __DIR__.'/../includes/private_networks.php';
$dsn=getenv('HOMEVLAD_TEST_MYSQL_DSN');
if (!$dsn || str_contains($dsn,'dbname=')) { fwrite(STDERR,"Set isolated HOMEVLAD_TEST_MYSQL_DSN without dbname\n"); exit(2); }
$p=new PDO($dsn,getenv('HOMEVLAD_TEST_MYSQL_USER'),getenv('HOMEVLAD_TEST_MYSQL_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$schema='homevlad_private_qa_'.bin2hex(random_bytes(8)); $p->exec("CREATE DATABASE `$schema` CHARACTER SET utf8mb4");
try {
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
    echo "PASS MariaDB schema, Unicode, retained state, idempotence and unique MAC reservations\n";
} finally { $p->exec("DROP DATABASE `$schema`"); }
