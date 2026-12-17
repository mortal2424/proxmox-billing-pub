CREATE TABLE IF NOT EXISTS project_services (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 owner_id INT NOT NULL,
 project_id INT NOT NULL,
 cluster_id INT NOT NULL,
 kind VARCHAR(16) NOT NULL,
 name VARCHAR(180) NOT NULL,
 details TEXT NOT NULL,
 state VARCHAR(24) NOT NULL,
 revision INT UNSIGNED NOT NULL DEFAULT 1,
 changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY project_service_name(owner_id,project_id,kind,name),
 KEY service_tasks(kind,state),
 FOREIGN KEY(cluster_id) REFERENCES proxmox_clusters(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS project_secret_versions (
 service_id INT UNSIGNED NOT NULL,
 revision INT UNSIGNED NOT NULL,
 sealed MEDIUMBLOB NOT NULL,
 actor_id INT NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(service_id,revision),
 FOREIGN KEY(service_id) REFERENCES project_services(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS dns_config (
 id TINYINT PRIMARY KEY,
 nameservers TEXT NOT NULL,
 reverse_zones TEXT NOT NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS dns_guest_links (
 guest_id INT PRIMARY KEY,
 service_id INT UNSIGNED NOT NULL,
 label VARCHAR(63) NOT NULL,
 UNIQUE KEY dns_name(service_id,label),
 FOREIGN KEY(service_id) REFERENCES project_services(id),
 FOREIGN KEY(guest_id) REFERENCES vms(id) ON DELETE CASCADE
) ENGINE=InnoDB;
