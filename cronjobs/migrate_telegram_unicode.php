<?php
require_once __DIR__ . '/../includes/cli_only.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/backup_database.php';
require_once __DIR__ . '/../includes/telegram_unicode_schema.php';
$mode = $argv[1] ?? '--check';
if ($argc > 2 || !in_array($mode, ['--check','--apply-offline'], true)) {
    fwrite(STDERR,"Usage: php cronjobs/migrate_telegram_unicode.php [--check|--apply-offline]\nBack up the database before --apply-offline.\n");
    exit(2);
}
try {
    if ($mode === '--apply-offline') $lock = backupOperationLock(dirname(__DIR__));
    $result = telegramConversationUnicodeSchema((new Database())->getConnection(), $mode === '--apply-offline');
    echo json_encode($result, JSON_THROW_ON_ERROR), PHP_EOL;
    exit($result['ready'] ? 0 : 1);
} catch (Throwable $error) {
    fwrite(STDERR, 'Telegram Unicode migration failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
