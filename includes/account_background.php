<?php
const CLOUD_BACKGROUNDS = ['slate'=>'Сланец','grid'=>'Точечная сетка','waves'=>'Волны'];

function accountBackground(int $uid, ?PDO $connection): string
{
    if (!$uid) return 'grid';
    try {
        if (!$connection) {
            require_once __DIR__.'/db.php';
            $connection = (new Database())->getConnection();
        }
        $query = $connection->prepare('SELECT preset FROM account_backgrounds WHERE user_id=?');
        $query->execute([$uid]);
        $value = $query->fetchColumn();
        return isset(CLOUD_BACKGROUNDS[$value]) ? $value : 'grid';
    } catch (Throwable $e) {
        if ($e->getCode() !== '42S02') error_log('Account background unavailable');
        return 'grid';
    }
}

function saveAccountBackground(PDO $db, int $uid, string $preset): void
{
    if ($uid < 1 || !isset(CLOUD_BACKGROUNDS[$preset])) throw new DomainException('Выберите фон из списка.');
    $db->exec('CREATE TABLE IF NOT EXISTS account_backgrounds (
        user_id INT PRIMARY KEY, preset VARCHAR(16) NOT NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB');
    $db->prepare('INSERT INTO account_backgrounds(user_id,preset) VALUES(?,?) ON DUPLICATE KEY UPDATE preset=VALUES(preset)')
        ->execute([$uid,$preset]);
}
