<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/yandex_images.php';
if (!is_file(yvDir().'/access.bin')) exit;
$lock=fopen(yvDir().'/worker.lock','c');
if (!flock($lock,LOCK_EX|LOCK_NB)) exit;
$cfg=yvLoad();
if (empty($cfg['enabled'])) exit;
$run=yvDir().'/run';
if (!file_exists($run) && is_file(yvDir().'/next') && time()<(int)file_get_contents(yvDir().'/next')) exit;
if (is_file($run)) unlink($run);
try {
    $db=(new Database())->getConnection();
    $db->exec('SET SESSION wait_timeout=28800');
    yvBackup($db,$cfg);
} catch(Throwable $e) {
    yvStatus(yvState(),$e instanceof DomainException?$e->getMessage():'Ошибка доступа к NAS или Диску. Следующая попытка через час.');
    yvWrite('next',(string)(time()+3600));
    error_log('Yandex worker '.get_class($e).' HTTP '.(int)$e->getCode().' line '.$e->getLine());
}
