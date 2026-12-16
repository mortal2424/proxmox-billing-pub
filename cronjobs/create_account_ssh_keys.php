<?php
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/db.php';
$pdo=(new Database())->getConnection();
if (($argv[1]??'')==='--apply') {
    $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS account_ssh_keys (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    name VARCHAR(80) NOT NULL,
    public_key VARCHAR(2048) CHARACTER SET ascii NOT NULL,
    fingerprint VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY owner_fingerprint (user_id,fingerprint),
    KEY owner_list (user_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SQL);
}
$pdo->query('SELECT id,user_id,name,public_key,fingerprint,created_at FROM account_ssh_keys LIMIT 0');
echo "SSH key storage ready\n";
