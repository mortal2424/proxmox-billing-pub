<?php

function billingUsesGuestId(PDO $pdo): bool
{
    $links = $pdo->query("SELECT COLUMN_NAME, REFERENCED_COLUMN_NAME
        FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='vm_billing' AND REFERENCED_TABLE_NAME='vms'")->fetchAll(PDO::FETCH_ASSOC);
    return $links === [['COLUMN_NAME'=>'guest_id', 'REFERENCED_COLUMN_NAME'=>'id']];
}

function migrateBillingGuestIds(PDO $pdo, bool $apply): array
{
    $foreignKeys = $pdo->query("SELECT CONSTRAINT_NAME,COLUMN_NAME,REFERENCED_COLUMN_NAME
        FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='vm_billing' AND REFERENCED_TABLE_NAME='vms'")->fetchAll(PDO::FETCH_ASSOC);
    $legacy = [];
    $modern = false;
    foreach ($foreignKeys as $key) {
        if ($key['COLUMN_NAME'] === 'vm_id' && $key['REFERENCED_COLUMN_NAME'] === 'vm_id') {
            $legacy[] = $key['CONSTRAINT_NAME'];
        } elseif ($key['COLUMN_NAME'] === 'guest_id' && $key['REFERENCED_COLUMN_NAME'] === 'id') {
            $modern = true;
        } else {
            throw new RuntimeException('Unexpected billing foreign key. Review schema before migrating.');
        }
    }
    if ($modern && !$legacy) return ['already_applied'=>true, 'unresolved'=>0];
    if ($modern) throw new RuntimeException('Mixed foreign keys. Review schema before migrating.');
    $mapping = 'SELECT b.id AS billing_id,MIN(v.id) AS guest_id,COUNT(v.id) AS matches
        FROM vm_billing b LEFT JOIN vms v ON v.vm_id=b.vm_id AND v.user_id=b.user_id GROUP BY b.id';
    $unresolved = (int)$pdo->query("SELECT COUNT(*) FROM ($mapping) AS candidates WHERE matches<>1")->fetchColumn();
    if ($unresolved > 0 || !$apply) return ['already_applied'=>false, 'unresolved'=>$unresolved];
    if (!$pdo->query("SHOW COLUMNS FROM vm_billing LIKE 'guest_id'")->fetch()) {
        $pdo->exec('ALTER TABLE vm_billing ADD COLUMN guest_id INT NULL AFTER id');
    }
    $pdo->exec("UPDATE vm_billing b JOIN ($mapping) AS candidates ON candidates.billing_id=b.id SET b.guest_id=candidates.guest_id WHERE candidates.matches=1");
    $changes = ['MODIFY guest_id INT NOT NULL', 'ADD CONSTRAINT vm_billing_guest_fk FOREIGN KEY (guest_id) REFERENCES vms(id) ON DELETE CASCADE'];
    foreach ($legacy as $name) $changes[] = 'DROP FOREIGN KEY `' . str_replace('`', '``', $name) . '`';
    $pdo->exec('ALTER TABLE vm_billing ' . implode(', ', $changes));
    return ['already_applied'=>false, 'unresolved'=>0];
}
