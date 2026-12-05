<?php
require_once __DIR__ . '/../includes/cli_only.php';
define('HOMEVLAD_UPDATER_CONTEXT', true);
require_once __DIR__ . '/../includes/backup_restore.php';

$command = $argv[1] ?? '';
$filename = $argv[2] ?? '';
$mode = $argv[3] ?? '';
if (!preg_match('/^[A-Za-z0-9_.-]+\.zip$/D', $filename)
    || ($command === 'check' ? $argc !== 3 : ($command !== 'restore' || $argc !== 4 || !in_array($mode, ['db', 'files', 'full'], true)))) {
    fwrite(STDERR, "Использование: php cronjobs/restore_backup.php check ИМЯ.zip\n"
        . "               php cronjobs/restore_backup.php restore ИМЯ.zip db|files|full\n");
    exit(2);
}

try {
    $root = dirname(__DIR__);
    $archive = $root . '/admin/backups/' . $filename;
    $plan = inspectBackupArchive($archive);
    $modes = [];
    if ($plan['database']) $modes[] = 'db';
    if ($plan['files']) $modes[] = 'files';
    if ($plan['database'] && $plan['files']) $modes[] = 'full';
    printf("ZIP: %d байт. Данные к распаковке: %d байт. Файлов: %d. Пропущено: %d.\n",
        $plan['archive_bytes'], $plan['bytes'], count($plan['files']), $plan['skipped']);
    $space = disk_free_space($root);
    foreach ($modes as $available) {
        $needed = backupRestoreRequiredSpace($root, $plan, $available);
        printf("%s: требуется ориентировочно %.2f ГиБ, свободно %.2f ГиБ.\n",
            $available, $needed / 1073741824, $space / 1073741824);
    }
    if ($command === 'check') exit(0);

    if (!in_array($mode, $modes, true)) throw new RuntimeException('В архиве нет выбранного компонента');
    if (!stream_isatty(STDIN)) throw new RuntimeException('Подтверждение требуется в интерактивном терминале');
    $hash = hash_file('sha256', $archive);
    if ($hash === false) throw new RuntimeException('Не удалось вычислить контрольную сумму ZIP');
    printf("Архив %s. Режим %s. Для замены данных введите ВОССТАНОВИТЬ: ", $filename, $mode);
    if (trim((string)fgets(STDIN)) !== 'ВОССТАНОВИТЬ') throw new RuntimeException('Операция отменена');
    if ($mode !== 'files') require_once __DIR__ . '/../includes/config.php';
    $result = performBackupRestore($root, $archive, $mode, $hash);
    printf("Восстановление завершено. Файлов: %d. База данных: %s. Страховочная копия: %s\n",
        $result['files'], $result['database'] ? 'восстановлена' : 'без изменений', $result['safety_directory']);
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
