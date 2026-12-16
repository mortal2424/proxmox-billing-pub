<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/license_guard.php';

// Credentials arrive via stdin, never via process arguments or Compose logs.
$email = trim((string)fgets(STDIN));
$password = rtrim((string)fgets(STDIN), "\r\n");
if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>254 ||
    strlen($password)<12 || strlen($password)>72 || str_contains($password, "\0")) {
    fwrite(STDERR,"Укажите корректную почту и пароль длиной 12–72 байта.\n");
    exit(1);
}
try {
    $db=(new Database())->getConnection();
    $lock="CONCAT('homevlad:first-admin:',LEFT(SHA2(DATABASE(),256),32))";
    if ((int)$db->query("SELECT GET_LOCK($lock,5)")->fetchColumn() !== 1) {
        throw new RuntimeException('Cannot acquire first admin lock');
    }
    try {
        if ($db->query('SELECT 1 FROM users WHERE is_admin=1 LIMIT 1')->fetchColumn()) {
            throw new DomainException('Администратор уже существует. Учётные записи не изменены.');
        }
        homevladLicensedMutation($db,['users'=>1],static function () use ($db,$email,$password) {
            $q=$db->prepare("INSERT INTO users(email,password_hash,is_admin,phone,first_name,last_name,full_name,email_verified,is_active)
                VALUES(?,?,1,'','Администратор','','Администратор',1,1)");
            $q->execute([$email,password_hash($password,PASSWORD_BCRYPT)]);
        });
    } finally {
        $db->query("SELECT RELEASE_LOCK($lock)")->closeCursor();
    }
    echo "Первый администратор создан.\n";
} catch (Throwable $error) {
    fwrite(STDERR,($error instanceof DomainException ? $error->getMessage() :
        'Не удалось создать администратора. Проверьте готовность БД, уникальность почты и лицензию.').PHP_EOL);
    exit(1);
}
