<?php
function nodeSetupSchema(PDO $pdo, bool $apply=false): array
{
    $columns=['proxmox_nodes'=>['setup_state'=>"VARCHAR(16) NOT NULL DEFAULT 'pending'",'setup_message'=>'VARCHAR(255) NULL','setup_at'=>'DATETIME NULL'],
        'vms'=>['admin_managed'=>'TINYINT(1) NOT NULL DEFAULT 0','source_admin_vm_id'=>'INT NULL']];
    $missing=[];
    foreach ($columns as $table=>$fields) foreach ($fields as $name=>$definition) {
        if (!$pdo->query("SHOW COLUMNS FROM `$table` LIKE '$name'")->fetch()) {
            $missing[]=$table.'.'.$name;
            if ($apply) $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$name` $definition");
        }
    }
    return ['ready'=>!$missing || $apply,'changed'=>(bool)$missing && $apply,'missing'=>$missing];
}
