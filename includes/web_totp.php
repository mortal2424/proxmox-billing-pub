<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
require_once __DIR__.'/account_totp.php';

// Called only after the password or signed Telegram response has been verified.
function startWebTotp(PDO $db, array $user): bool
{
    $row=accountTotpRow($db,(int)$user['id']);
    if ($row===null) return false;
    if (empty($user['is_active']) || !isset($user['auth_generation']) || !session_regenerate_id(true)) {
        throw new RuntimeException('Не удалось начать проверку входа.');
    }
    $_SESSION=['web_totp'=>[
        'id'=>(int)$user['id'], 'expires'=>time()+300, 'csrf'=>bin2hex(random_bytes(32)),
        'binding'=>webTotpBinding($user,$row)
    ]];
    return true;
}

function webTotpBinding(array $user,array $row): string
{
    return hash('sha256',serialize([(int)$user['id'],(string)$user['auth_generation'],
        $user['password_hash']??null,$user['telegram_id']??null,(int)$user['is_admin'],$row['secret_box']]));
}

function finishWebTotp(PDO $db, mixed $csrf, mixed $code): void
{
    $pending=$_SESSION['web_totp']??null;
    if (!$pending || $pending['expires']<=time() || !is_string($csrf) || !hash_equals($pending['csrf'],$csrf)) {
        throw new RuntimeException('Срок действия формы истёк. Начните вход заново.');
    }
    $q=$db->prepare('SELECT * FROM users WHERE id=?');
    $q->execute([$pending['id']]);
    $user=$q->fetch(PDO::FETCH_ASSOC);
    $row=accountTotpRow($db,$pending['id']);
    if (!$user || empty($user['is_active']) || !$row || !hash_equals($pending['binding'],webTotpBinding($user,$row))) {
        unset($_SESSION['web_totp']);
        throw new RuntimeException('Настройки аккаунта изменились. Начните вход заново.');
    }
    accountTotpVerify($db,$pending['id'],$code,true);
    unset($_SESSION['web_totp']);
    openAccountSession($user);
}
