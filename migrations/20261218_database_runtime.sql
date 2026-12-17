ALTER TABLE proxmox_clusters ADD COLUMN IF NOT EXISTS service_flags VARCHAR(120) NULL;
UPDATE proxmox_clusters z SET service_flags=IF(EXISTS(SELECT 1 FROM proxmox_nodes n JOIN managed_database_templates t ON t.node_id=n.id WHERE n.cluster_id=z.id),'load_balancer,database','load_balancer') WHERE service_flags IS NULL;
CREATE TABLE IF NOT EXISTS managed_db_accounts (
 instance_id INT UNSIGNED NOT NULL,
 db_name VARCHAR(32) NOT NULL,
 login VARCHAR(32) NOT NULL,
 secret VARCHAR(255) NOT NULL,
 PRIMARY KEY(instance_id,login),
 FOREIGN KEY(instance_id) REFERENCES managed_instances(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS managed_db_tasks (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 instance_id INT UNSIGNED NOT NULL,
 actor_id INT NOT NULL,
 operation VARCHAR(24) NOT NULL,
 payload TEXT NOT NULL,
 state VARCHAR(16) NOT NULL DEFAULT 'queued',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 KEY db_pending(state,id),
 FOREIGN KEY(instance_id) REFERENCES managed_instances(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS managed_db_stats (
 instance_id INT UNSIGNED NOT NULL PRIMARY KEY,
 sample TEXT NULL,
 checked_at DATETIME NULL,
 backups TEXT NULL,
 last_backup DATETIME NULL,
 last_attempt DATETIME NULL,
 FOREIGN KEY(instance_id) REFERENCES managed_instances(id) ON DELETE CASCADE
) ENGINE=InnoDB;
