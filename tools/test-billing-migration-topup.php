<?php
require __DIR__ . '/../includes/billing_schema.php';
require __DIR__ . '/../includes/customer_topup.php';
require __DIR__ . '/../includes/payment_settings.php';

// Creates a disposable schema and never accepts an application database name.
$dsn = getenv('HOMEVLAD_TEST_MYSQL_DSN');
if (!$dsn || str_contains($dsn, 'dbname=')) { fwrite(STDERR, "Set HOMEVLAD_TEST_MYSQL_DSN without dbname\n"); exit(2); }
$pdo = new PDO($dsn, getenv('HOMEVLAD_TEST_MYSQL_USER'), getenv('HOMEVLAD_TEST_MYSQL_PASSWORD'), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$schema = 'homevlad_qa_' . bin2hex(random_bytes(8));
$pdo->exec("CREATE DATABASE `$schema` CHARACTER SET utf8mb4");
$pdo->exec("USE `$schema`");
function billingCheck(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
try {
    $pdo->exec('CREATE TABLE users(id INT PRIMARY KEY) ENGINE=InnoDB');
    $pdo->exec('INSERT INTO users VALUES(1),(2)');
    $pdo->exec('CREATE TABLE vms(id INT PRIMARY KEY,node_id INT,vm_id INT,user_id INT,INDEX(vm_id)) ENGINE=InnoDB');
    $pdo->exec('CREATE TABLE vm_billing(id INT PRIMARY KEY,vm_id INT,user_id INT,amount DECIMAL(10,2),FOREIGN KEY(vm_id) REFERENCES vms(vm_id) ON DELETE CASCADE) ENGINE=InnoDB');
    $pdo->exec('INSERT INTO vms VALUES(10,1,120,1),(11,2,120,2)');
    $pdo->exec('INSERT INTO vm_billing VALUES(20,120,1,5.25),(21,120,2,7.50)');
    billingCheck(!billingUsesGuestId($pdo), 'Legacy schema misdetected');
    billingCheck(migrateBillingGuestIds($pdo, false)['unresolved'] === 0, 'Owner mapping rejected');
    billingCheck(!$pdo->query("SHOW COLUMNS FROM vm_billing LIKE 'guest_id'")->fetch(), 'Check mode changed schema');
    $pdo->exec('INSERT INTO vms VALUES(12,3,120,1)');
    billingCheck(migrateBillingGuestIds($pdo, true)['unresolved'] === 1, 'Ambiguous migration accepted');
    billingCheck(!$pdo->query("SHOW COLUMNS FROM vm_billing LIKE 'guest_id'")->fetch(), 'Ambiguous migration changed schema');
    $pdo->exec('DELETE FROM vms WHERE id=12');
    $pdo->exec('DELETE FROM vm_billing');
    $pdo->exec('INSERT INTO vm_billing VALUES(20,120,1,5.25),(21,120,2,7.50)');
    migrateBillingGuestIds($pdo, true);
    billingCheck(billingUsesGuestId($pdo), 'New foreign key missing');
    billingCheck((int)$pdo->query('SELECT guest_id FROM vm_billing WHERE id=20')->fetchColumn() === 10, 'Owner mapping changed');
    billingCheck((float)$pdo->query('SELECT amount FROM vm_billing WHERE id=21')->fetchColumn() === 7.5, 'Migration changed amount');
    billingCheck(migrateBillingGuestIds($pdo, true)['already_applied'], 'Migration retry changed schema');
    $pdo->exec('DELETE FROM vms WHERE id=10');
    billingCheck((int)$pdo->query('SELECT COUNT(*) FROM vm_billing WHERE id=21')->fetchColumn() === 1, 'Cascade crossed node boundary');
    $pdo->exec('CREATE TABLE payments(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,amount DECIMAL(10,2),description VARCHAR(255),status VARCHAR(20),control_word VARCHAR(50),payment_method VARCHAR(20),invoice_number VARCHAR(50),created_at DATETIME) ENGINE=InnoDB');
    $input = ['amount'=>'1000','payment_method'=>'card','topup_request'=>str_repeat('a',32)];
    $first = createCustomerTopup($pdo, 1, $input, ['card']);
    $again = createCustomerTopup($pdo, 1, $input, ['card']);
    billingCheck((int)$first['id'] === (int)$again['id'], 'Payment retry duplicated request');
    billingCheck((int)$pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn() === 1, 'Extra payments');
    try { createCustomerTopup($pdo, 1, array_replace($input, ['amount'=>'2000']), ['card']); throw new RuntimeException('Accepted changed amount'); }
    catch (DomainException) {}
    try { createCustomerTopup($pdo, 1, $input, []); throw new RuntimeException('Accepted disabled method'); }
    catch (InvalidArgumentException) {}
    foreach (['NaN','1e3','49','50001','100.10'] as $invalid) {
        try { createCustomerTopup($pdo, 1, array_replace($input, ['amount'=>$invalid]), ['card']); throw new RuntimeException('Accepted invalid amount'); }
        catch (InvalidArgumentException) {}
    }
    savePanelPaymentSettings($pdo, ['invoice_style'=>'modern','sbp_phone'=>'+79990000000','sbp_bank'=>'Fixture','sbp_recipient'=>'Fixture']);
    $settings = panelPaymentSettings($pdo);
    billingCheck($settings['invoice_style'] === 'modern', 'Settings lost');
    billingCheck(availableTopupMethods($settings, false) === ['sbp'], 'Incomplete method enabled');
    echo "PASS MariaDB migration, ambiguity rejection, repeat migration, node cascade isolation, payment retries and settings\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
    $pdo->exec("DROP DATABASE `$schema`");
}
