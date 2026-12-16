CREATE TABLE IF NOT EXISTS cloud_projects (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 owner_id INT NOT NULL,
 name VARCHAR(80) NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY owner_name(owner_id,name),
 CONSTRAINT hv_projects_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS project_members (
 project_id INT NOT NULL,
 user_id INT NOT NULL,
 role ENUM('admin','editor','reader') NOT NULL,
 PRIMARY KEY(project_id,user_id),
 CONSTRAINT hv_pm_project FOREIGN KEY(project_id) REFERENCES cloud_projects(id) ON DELETE CASCADE,
 CONSTRAINT hv_pm_account FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS project_invites (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 project_id INT NOT NULL,
 email VARCHAR(255) NOT NULL,
 token_hash CHAR(64) NOT NULL,
 role ENUM('admin','editor','reader') NOT NULL,
 expires_at DATETIME NOT NULL,
 UNIQUE KEY invitation(project_id,email),
 CONSTRAINT hv_pi_project FOREIGN KEY(project_id) REFERENCES cloud_projects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS project_events (
 id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 actor_id INT NOT NULL, project_id INT NOT NULL, event_type VARCHAR(32) NOT NULL,
 details TEXT NOT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY history(project_id,id)
) ENGINE=InnoDB;
ALTER TABLE vms ADD COLUMN IF NOT EXISTS project_id INT NOT NULL DEFAULT 0, ADD INDEX IF NOT EXISTS hv_project_scope(user_id,project_id);
ALTER TABLE private_networks ADD COLUMN IF NOT EXISTS project_id INT NOT NULL DEFAULT 0, ADD INDEX IF NOT EXISTS hv_project_scope(user_id,project_id);
ALTER TABLE l3vpn_networks ADD COLUMN IF NOT EXISTS project_id INT NOT NULL DEFAULT 0, ADD INDEX IF NOT EXISTS hv_project_scope(user_id,project_id);
ALTER TABLE l3vpn_jobs ADD COLUMN IF NOT EXISTS project_id INT NOT NULL DEFAULT 0, ADD INDEX IF NOT EXISTS hv_project_scope(user_id,project_id);
