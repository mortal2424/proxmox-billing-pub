<?php
require __DIR__.'/../includes/node_resource_capacity.php';
$dsn=getenv('HOMEVLAD_TEST_MYSQL_DSN');
if(!$dsn||str_contains($dsn,'dbname=')){fwrite(STDERR,"Set HOMEVLAD_TEST_MYSQL_DSN without dbname\n");exit(2);}
$p=new PDO($dsn,getenv('HOMEVLAD_TEST_MYSQL_USER'),getenv('HOMEVLAD_TEST_MYSQL_PASSWORD'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$schema='homevlad_capacity_qa_'.bin2hex(random_bytes(8));$p->exec("CREATE DATABASE `$schema` CHARACTER SET utf8mb4");
try{
    $p->exec("USE `$schema`");$p->exec('CREATE TABLE proxmox_nodes(id INT PRIMARY KEY,node_name VARCHAR(50)) ENGINE=InnoDB');$p->exec("INSERT INTO proxmox_nodes VALUES(1,'node1'),(2,'node2')");
    if(nodeCapacityPolicySchema($p)['ready'])throw new RuntimeException('Missing schema not detected');
    if(!nodeCapacityPolicySchema($p,true)['changed'])throw new RuntimeException('Migration not applied');
    if((int)$p->query('SELECT SUM(enforce_resource_capacity) FROM proxmox_nodes')->fetchColumn()!==0)throw new RuntimeException('Existing nodes enabled unexpectedly');
    $p->exec('UPDATE proxmox_nodes SET enforce_resource_capacity=1 WHERE id=1');
    if(nodeCapacityPolicySchema($p,true)['changed'])throw new RuntimeException('Migration not idempotent');
    $p->exec("INSERT INTO proxmox_nodes(id,node_name)VALUES(3,'node3')");
    if((int)$p->query('SELECT enforce_resource_capacity FROM proxmox_nodes WHERE id=3')->fetchColumn()!==0)throw new RuntimeException('New node not disabled by default');
    if((int)$p->query('SELECT enforce_resource_capacity FROM proxmox_nodes WHERE id=1')->fetchColumn()!==1)throw new RuntimeException('Policy overwritten');
    echo "PASS schema check, safe disabled defaults for existing/new nodes, per-node policy and idempotent migration\n";
}finally{$p->exec("DROP DATABASE `$schema`");}
