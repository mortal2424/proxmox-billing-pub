<?php
require __DIR__ . '/../includes/workspace_summary.php';
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE users(id INT,is_active INT,balance DECIMAL,bonus_balance DECIMAL)');
$pdo->exec('CREATE TABLE vms(user_id INT,status TEXT,project_id INT DEFAULT 0)');
$pdo->exec('CREATE TABLE tickets(user_id INT,status TEXT)');
$pdo->exec('INSERT INTO users VALUES(1,1,1250,200),(2,1,9000,0),(3,0,42,0)');
$pdo->exec("INSERT INTO vms(user_id,status) VALUES(1,'running'),(1,'stopped'),(1,'deleted'),(2,'running'),(2,'running')");
$pdo->exec("INSERT INTO tickets VALUES(1,'answered'),(1,'closed'),(2,'open')");
$pdo->exec("INSERT INTO vms VALUES(1,'running',12)");
$summary = workspaceAccountSummary($pdo, 1);
if ((float)$summary['balance'] !== 1250.0 || (int)$summary['resources'] !== 2 || (int)$summary['running'] !== 1 || (int)$summary['tickets'] !== 1) {
    throw new RuntimeException('Sidebar summary crossed account boundary or counted deleted resources');
}
if (workspaceAccountSummary($pdo, 3) !== null || workspaceAccountSummary($pdo, 999) !== null) throw new RuntimeException('Inactive or absent account accepted');
echo "PASS sidebar account isolation, active resources, ticket status and inactive-account handling\n";
