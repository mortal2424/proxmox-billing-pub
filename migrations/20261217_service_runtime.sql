CREATE TABLE IF NOT EXISTS managed_service_nodes (
 node_id INT PRIMARY KEY,
 template_vmid INT UNSIGNED NOT NULL,
 enabled TINYINT NOT NULL DEFAULT 0,
 CONSTRAINT service_template_node FOREIGN KEY(node_id) REFERENCES proxmox_nodes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS managed_instances (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 service_id INT UNSIGNED NOT NULL UNIQUE,
 user_id INT NOT NULL,
 project_id INT NOT NULL,
 actor_id INT NOT NULL,
 node_id INT NOT NULL,
 network_id INT NOT NULL,
 address VARCHAR(15) CHARACTER SET ascii NOT NULL,
 marker CHAR(32) CHARACTER SET ascii NOT NULL UNIQUE,
 template_vmid INT UNSIGNED NOT NULL,
 vmid INT UNSIGNED NULL,
 spec TEXT NOT NULL,
 vcpu INT NOT NULL,
 ram_mib INT NOT NULL,
 disk_gib INT NOT NULL,
 hourly_cents INT UNSIGNED NOT NULL,
 state VARCHAR(24) CHARACTER SET ascii NOT NULL,
 paid_until BIGINT UNSIGNED NOT NULL DEFAULT 0,
 next_check BIGINT UNSIGNED NOT NULL DEFAULT 0,
 message VARCHAR(255) NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY service_vmid(node_id,vmid),
 UNIQUE KEY service_address(network_id,address),
 KEY service_owner(user_id,project_id),
 KEY service_tick(next_check),
 CONSTRAINT runtime_service FOREIGN KEY(service_id) REFERENCES managed_services(id),
 CONSTRAINT runtime_node FOREIGN KEY(node_id) REFERENCES proxmox_nodes(id),
 CONSTRAINT runtime_network FOREIGN KEY(network_id) REFERENCES private_networks(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS managed_service_charges (
 instance_id INT UNSIGNED NOT NULL,
 period_start BIGINT UNSIGNED NOT NULL,
 user_id INT NOT NULL,
 service_id INT UNSIGNED NOT NULL,
 cents INT UNSIGNED NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(instance_id,period_start),
 KEY service_debits(user_id,service_id)
) ENGINE=InnoDB;
