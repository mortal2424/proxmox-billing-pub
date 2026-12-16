<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/cli_only.php';
require_once __DIR__.'/../includes/db.php';
require_once __DIR__.'/../includes/version.php';

function dockerRun(array $command, ?string $input = null): void
{
    $stdin = $input === null ? STDIN : ['file', $input, 'r'];
    $process = proc_open($command, [$stdin, STDOUT, STDERR], $pipes, dirname(__DIR__));
    if (!is_resource($process) || proc_close($process) !== 0) {
        throw new RuntimeException('Schema command failed');
    }
}

function dockerSql(PDO $db, string $path): void
{
    $sql = file_get_contents(dirname(__DIR__).'/'.$path);
    if (!$sql) throw new RuntimeException("Missing SQL: $path");
    $db->exec($sql);
}

function dockerCheck(PDO $db, array $tables): void
{
    foreach ($tables as $table=>$columns) {
        $db->query("SELECT $columns FROM `$table` LIMIT 0")->closeCursor();
    }
}

function dockerUpgrade(PDO $db): void
{
    if (!(int)$db->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn()) {
        echo "Importing empty database\n";
        putenv('MYSQL_PWD='.DB_PASS);
        try {
            dockerRun(['mysql','--host='.DB_HOST,'--user='.DB_USER,'--ssl=0','--database='.DB_NAME], dirname(__DIR__).'/install/sql-install.sql');
        } finally {
            putenv('MYSQL_PWD');
        }
    }
    dockerCheck($db,['users'=>'id,email','vms'=>'id,user_id','proxmox_nodes'=>'id','proxmox_clusters'=>'id','system_versions'=>'version']);
    $db->exec("CREATE TABLE IF NOT EXISTS homevlad_schema_migrations (
        migration VARCHAR(100) CHARACTER SET ascii PRIMARY KEY,
        image_version VARCHAR(64) NOT NULL,
        applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB");
    $done = $db->query('SELECT migration FROM homevlad_schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
    $record = $db->prepare('INSERT INTO homevlad_schema_migrations(migration,image_version) VALUES(?,?)');

    // Independent of system_versions, which belongs to the signed package updater.
    // Append immutable IDs in dependency order. Each step must tolerate interrupted DDL.
    $steps = [
        '001-base' => [static function () {
            foreach (['cronjobs/create_cloud_image_settings.php','cronjobs/create_guest_initial_passwords.php',
                'cronjobs/create_mobile_device_tokens.php','tools/migrate-zone-access.php',
                'tools/migrate-account-security.php','cronjobs/create_node_placement_pools.php'] as $file) {
                dockerRun([PHP_BINARY,$file]);
            }
        }, ['users'=>'auth_generation','password_resets'=>'token_digest','cloud_image_settings'=>'node_id','guest_initial_passwords'=>'guest_id',
            'mobile_device_tokens'=>'token_hash','proxmox_clusters'=>'allowed_user_ids',
            'node_placement_pools'=>'display_name']],
        '002-account-ssh' => [static function () {
            dockerRun([PHP_BINARY,'cronjobs/create_account_ssh_keys.php','--apply']);
        }, ['account_ssh_keys'=>'id,user_id,name,public_key,fingerprint,created_at']],
        '003-vlan' => [static function () use ($db) {
            dockerSql($db,'install/private-networks.sql');
            dockerSql($db,'install/l3vpn.sql');
            dockerSql($db,'install/l3vpn-jobs.sql');
            $db->exec('ALTER TABLE private_networks ADD COLUMN IF NOT EXISTS transport_port VARCHAR(15) DEFAULT NULL');
            $db->exec('ALTER TABLE proxmox_nodes ADD COLUMN IF NOT EXISTS l3vpn_bridge VARCHAR(15) DEFAULT NULL');
            dockerSql($db,'install/l3vpn-guest-ips.sql');
        }, ['private_networks'=>'id,user_id,transport_port','private_network_members'=>'network_id,vm_record_id',
            'proxmox_nodes'=>'l3vpn_bridge','l3vpn_networks'=>'id,user_id,reserved_vlan','l3vpn_nodes'=>'vpn_id,node_id',
            'l3vpn_history'=>'vpn_id','l3vpn_jobs'=>'id,user_id,payload,active_key,state','l3vpn_guest_ips'=>'network_id,vm_record_id,vpn_id,address,state']],
        '004-projects' => [static function () use ($db) {
            dockerSql($db,'migrations/20261216_projects.sql');
        }, ['cloud_projects'=>'id,owner_id,name','project_members'=>'project_id,user_id,role',
            'project_invites'=>'project_id,email,token_hash,expires_at','project_events'=>'project_id,actor_id,event_type',
            'vms'=>'project_id','private_networks'=>'project_id','l3vpn_networks'=>'project_id','l3vpn_jobs'=>'project_id']],
        '005-project-names' => [static function () use ($db) {
            dockerSql($db,'migrations/20261216_rename_projects.sql');
        }, ['users'=>'personal_project_name']],
    ];
    if (array_diff($done,array_keys($steps))) throw new RuntimeException('Unknown schema version. Check image version before downgrade.');
    foreach ($steps as $id=>[$apply,$tables]) {
        $pending = !in_array($id,$done,true);
        echo ($pending ? 'Applying ' : 'Checking ').$id.PHP_EOL;
        if ($pending) $apply();
        dockerCheck($db,$tables);
        if ($pending) $record->execute([$id,HOMEVLAD_VERSION]);
    }
}

try {
    $db=(new Database())->getConnection();
    $lock='homevlad:schema:'.substr(hash('sha256',DB_NAME),0,32);
    if ((int)$db->query('SELECT GET_LOCK('.$db->quote($lock).',120)')->fetchColumn() !== 1) {
        throw new RuntimeException('Database migration lock unavailable');
    }
    try {
        dockerUpgrade($db);
    } finally {
        $db->query('SELECT RELEASE_LOCK('.$db->quote($lock).')')->closeCursor();
    }
    echo 'Database schema ready for v'.HOMEVLAD_VERSION.PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR,'Database initialization stopped: '.$e->getMessage().PHP_EOL);
    exit(1);
}
