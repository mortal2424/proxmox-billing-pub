CREATE TABLE IF NOT EXISTS database_image_jobs (
 node_id INT NOT NULL,
 engine VARCHAR(16) NOT NULL,
 desired VARCHAR(24) NOT NULL,
 installed VARCHAR(24) NULL,
 installed_vmid INT UNSIGNED NULL,
 state VARCHAR(16) NOT NULL,
 changed TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(node_id,engine),
 FOREIGN KEY(node_id) REFERENCES proxmox_nodes(id) ON DELETE CASCADE
) ENGINE=InnoDB;
INSERT IGNORE INTO database_image_jobs(node_id,engine,desired,installed,installed_vmid,state)
 SELECT node_id,engine,version,version,template_vmid,'ready' FROM managed_database_templates;
