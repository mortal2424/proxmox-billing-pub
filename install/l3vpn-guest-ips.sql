CREATE TABLE IF NOT EXISTS l3vpn_guest_ips (
    network_id INT NOT NULL,
    vm_record_id INT NOT NULL,
    vpn_id INT NOT NULL,
    address VARCHAR(15) CHARACTER SET ascii DEFAULT NULL,
    state VARCHAR(16) NOT NULL DEFAULT 'queued',
    message VARCHAR(255) NOT NULL DEFAULT '',
    requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY(network_id,vm_record_id),
    UNIQUE KEY vpn_address(vpn_id,address),
    KEY tasks(state,requested_at),
    CONSTRAINT guest_ip_member FOREIGN KEY(network_id,vm_record_id)
        REFERENCES private_network_members(network_id,vm_record_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
