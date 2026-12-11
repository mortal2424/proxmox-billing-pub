<?php
require_once __DIR__ . '/../includes/cli_only.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/backup_database.php';

$mode = $argv[1] ?? '--check';
if ($argc > 2 || !in_array($mode, ['--check', '--apply-offline'], true)) {
    fwrite(STDERR, "Usage: php cronjobs/migrate_vm_billing_guest_ids.php [--check|--apply-offline]\n");
    exit(2);
}

try {
    if ($mode === '--apply-offline') {
        $lock = backupOperationLock(dirname(__DIR__));
    }
    $pdo = (new Database())->getConnection();
    require_once __DIR__ . '/../includes/billing_schema.php';
    $result = migrateBillingGuestIds($pdo, $mode === '--apply-offline');
    if ($result['already_applied']) {
        echo "Billing guest ID migration already applied.\n";
    } else {
        echo 'Unresolved billing rows: ' . $result['unresolved'] . PHP_EOL;
        if ($result['unresolved'] > 0) exit(1);
        if ($mode === '--apply-offline') echo "Billing now references vms.id.\n";
    }
} catch (Throwable $error) {
    fwrite(STDERR, "Migration failed: " . $error->getMessage() . PHP_EOL);
    exit(1);
}
