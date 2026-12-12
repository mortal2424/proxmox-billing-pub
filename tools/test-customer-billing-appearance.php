<?php
require __DIR__ . '/../includes/billing_debit_history.php';
require __DIR__ . '/../includes/panel_appearance.php';

$dsn = getenv('HOMEVLAD_TEST_MYSQL_DSN');
if (!$dsn || str_contains($dsn, 'dbname=')) {
    fwrite(STDERR, "Set HOMEVLAD_TEST_MYSQL_DSN without dbname\n");
    exit(2);
}
$pdo = new PDO($dsn, getenv('HOMEVLAD_TEST_MYSQL_USER'), getenv('HOMEVLAD_TEST_MYSQL_PASSWORD'), [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_EMULATE_PREPARES => false,
]);
$schema = 'homevlad_ledger_qa_' . bin2hex(random_bytes(8));
$pdo->exec("CREATE DATABASE $schema CHARACTER SET utf8mb4");
try {
    $pdo->exec("USE $schema");
    $pdo->exec('CREATE TABLE proxmox_nodes (id INT PRIMARY KEY, node_name VARCHAR(50))');
    $pdo->exec('CREATE TABLE vms (id INT PRIMARY KEY, user_id INT, vm_id INT, vm_type VARCHAR(4), hostname VARCHAR(50), created_at DATETIME, node_id INT)');
    $pdo->exec('CREATE TABLE transactions (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, type VARCHAR(10), amount DECIMAL(10,6), description VARCHAR(255), balance_type VARCHAR(10), created_at DATETIME, metadata TEXT)');
    $pdo->exec("INSERT INTO proxmox_nodes VALUES (1,'alpha'),(2,'omega')");
    $pdo->exec("INSERT INTO vms VALUES
        (1,1,110,'qemu','VM на alpha','2026-01-01',1),
        (2,1,110,'qemu','VM на omega','2026-01-01',2),
        (3,1,110,'lxc','Контейнер','2026-01-01',1),
        (4,2,110,'lxc','Чужой контейнер','2026-01-01',2)");
    $insert = $pdo->prepare("INSERT INTO transactions (user_id, type, amount, description, balance_type, created_at, metadata)
        VALUES (?, 'debit', ?, ?, 'main', ?, ?)");
    foreach ([
        [1, 1, 'Списание за ВМ #110 (работает)', '2026-01-02 00:00:00', '{"guest_id":1}'],
        [1, 2, 'Списание за ВМ #110 (работает)', '2026-01-02 23:59:59', '{"guest_id":2}'],
        [1, 4, 'Списание за ВМ #110 (работает)', '2026-01-02 00:00:00', null],
        [1, 8, 'Списание за контейнер #110 (работает)', '2026-01-02 23:59:59', 'old malformed data'],
        [1, 16, 'Списание за контейнер #110 (работает)', '2026-01-03 00:00:00', null],
        [2, 32, 'Списание за контейнер #110 (работает)', '2026-01-02 23:59:59', '{"guest_id":4}'],
    ] as $row) {
        $insert->execute($row);
    }

    $guests = billingDebitGuests($pdo, 1);
    if (count($guests) !== 3 || isset($guests[4]) || $guests[2]['node_name'] !== 'omega') {
        throw new RuntimeException('Guest picker crossed account boundaries or lost node labels');
    }
    $query = ['debits_from' => '2026-01-02', 'debits_to' => '2026-01-02', 'debits_timeframe' => 'day'];
    foreach ([1 => 1, 2 => 2, 3 => 8] as $id => $amount) {
        $filters = billingDebitHistoryFilters($query + ['debits_guest' => $id]);
        $history = loadBillingDebitHistory($pdo, 1, $filters, $guests);
        if ($history['total'] !== 1 || (float) $history['amount'] !== (float) $amount) {
            throw new RuntimeException("Incorrect attribution or dates for guest $id");
        }
    }
    $badGuest = loadBillingDebitHistory($pdo, 1, billingDebitHistoryFilters($query + ['debits_guest' => 4]), $guests);
    $reversed = loadBillingDebitHistory($pdo, 1, billingDebitHistoryFilters(['debits_from'=>'2026-01-03', 'debits_to'=>'2026-01-02']), $guests);
    if (empty($badGuest['error']) || empty($reversed['error']) || billingDebitDate('2026-02-30') !== '') {
        throw new RuntimeException('Invalid guest or date range accepted');
    }

    savePanelAppearance($pdo, '  Тест & облако  ', true);
    savePanelAppearance($pdo, 'Тест & облако', false);
    $appearance = panelAppearance($pdo);
    if ($appearance !== ['name'=>'Тест & облако', 'allow_layout_switch'=>false]
        || panelNameHtml() !== 'Тест &amp; облако'
        || !customerUsesNewLayout($appearance, 'classic')
        || customerUsesNewLayout(['allow_layout_switch'=>true], 'classic')) {
        throw new RuntimeException('Appearance settings, HTML escaping or layout policy failed');
    }
    echo "PASS inclusive dates, guest isolation, legacy debit attribution and appearance settings\n";
} finally {
    $pdo->exec("DROP DATABASE $schema");
}
