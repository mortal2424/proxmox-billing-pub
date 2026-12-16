<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/guest_password_reset.php';

try {
    stream_set_timeout(STDIN, 5);
    $input=json_decode((string)fgets(STDIN,2048),true,8,JSON_THROW_ON_ERROR);
    if (!in_array($input['action']??null,['check','reset'],true)
        || !is_int($input['id']??null) || !is_int($input['owner']??null)
        || !is_string($input['login']??null) || !is_string($input['revision']??null)) {
        throw new RuntimeException('Invalid request');
    }
    $pdo=(new Database())->getConnection();
    $q=$pdo->prepare("SELECT v.* FROM vms v JOIN users u ON u.id=v.user_id
        WHERE v.id=? AND v.user_id=? AND u.is_active=1 AND v.status IN ('running','stopped')");
    $q->execute([$input['id'],$input['owner']]);
    $vm=$q->fetch(PDO::FETCH_ASSOC);
    if (!$vm) throw new DomainException('Ресурс недоступен.');
    resetGuestOsPassword($pdo,$vm,$input['owner'],$input['login'],$input['revision'],$input['action']==='check');
    echo "OK\n";
} catch (DomainException $e) {
    echo 'DENIED '.$e->getMessage()."\n";
} catch (Throwable $e) {
    error_log('Guest reset worker failed: '.get_class($e));
    echo "FAILED\n";
}
