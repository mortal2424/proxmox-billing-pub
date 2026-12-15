CREATE TABLE IF NOT EXISTS private_networks (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    node_id INT NOT NULL,
    name VARCHAR(60) NOT NULL,
    subnet VARCHAR(18) CHARACTER SET ascii NOT NULL,
    bridge VARCHAR(15) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    marker CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    state VARCHAR(16) NOT NULL DEFAULT 'creating',
    nat_enabled TINYINT(1) NOT NULL DEFAULT 0,
    dhcp_enabled TINYINT(1) NOT NULL DEFAULT 0,
    services_state VARCHAR(16) NOT NULL DEFAULT 'off',
    transport_port VARCHAR(15) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY private_node_bridge (node_id,bridge),
    UNIQUE KEY private_marker (marker),
    KEY private_owner (user_id,node_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS private_network_members (
    network_id INT NOT NULL,
    vm_record_id INT NOT NULL,
    slot VARCHAR(5) CHARACTER SET ascii NOT NULL,
    mac CHAR(17) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    state VARCHAR(16) NOT NULL DEFAULT 'attention',
    PRIMARY KEY (network_id,vm_record_id),
    UNIQUE KEY private_guest_slot (vm_record_id,slot),
    UNIQUE KEY private_mac (mac)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS l3vpn_networks (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 user_id INT NOT NULL,
 vlan SMALLINT UNSIGNED NOT NULL,
 reserved_vlan SMALLINT UNSIGNED NULL UNIQUE,
 name VARCHAR(60) NOT NULL,
 subnet VARCHAR(18) NOT NULL,
 state VARCHAR(16) NOT NULL DEFAULT 'pending',
 ticket_id INT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY l3vpn_owner (user_id,state)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS l3vpn_nodes (
 vpn_id INT NOT NULL,
 node_id INT NOT NULL,
 zone_id INT NOT NULL,
 zone_name VARCHAR(255) NOT NULL,
 node_name VARCHAR(50) NOT NULL,
 trunk VARCHAR(15) NOT NULL,
 bridge VARCHAR(15) NOT NULL,
 marker CHAR(32) NOT NULL,
 network_id INT NULL UNIQUE,
 cleanup_checked_at TIMESTAMP NULL DEFAULT NULL,
 state VARCHAR(16) NOT NULL DEFAULT 'pending',
 PRIMARY KEY (vpn_id,node_id),
 UNIQUE KEY l3vpn_node_bridge (node_id,bridge)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS l3vpn_history (
 id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
 vpn_id INT NOT NULL,
 user_id INT NOT NULL,
 actor_id INT NOT NULL,
 event VARCHAR(24) NOT NULL,
 detail TEXT NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY l3vpn_history_vpn (vpn_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
