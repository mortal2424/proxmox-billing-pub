CREATE TABLE IF NOT EXISTS managed_database_templates (
 node_id INT NOT NULL,
 engine VARCHAR(16) NOT NULL,
 template_vmid INT UNSIGNED NOT NULL,
 version VARCHAR(24) NOT NULL,
 PRIMARY KEY(node_id,engine),
 UNIQUE KEY database_template_id(node_id,template_vmid),
 FOREIGN KEY(node_id) REFERENCES proxmox_nodes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO managed_service_plans(kind,code,title,vcpu,ram_mib,disk_gib)
VALUES ('database','standard','Standard',2,2048,20), ('database','plus','Plus',4,4096,40)
ON DUPLICATE KEY UPDATE code=VALUES(code);
