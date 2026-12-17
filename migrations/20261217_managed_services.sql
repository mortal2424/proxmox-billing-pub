CREATE TABLE IF NOT EXISTS managed_service_plans (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kind VARCHAR(32) CHARACTER SET ascii NOT NULL,
    code VARCHAR(32) CHARACTER SET ascii NOT NULL,
    title VARCHAR(80) NOT NULL,
    vcpu SMALLINT UNSIGNED NOT NULL,
    ram_mib INT UNSIGNED NOT NULL,
    disk_gib INT UNSIGNED NOT NULL,
    hourly_price DECIMAL(12,6) UNSIGNED NULL,
    UNIQUE KEY service_plan_code(kind,code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS managed_services (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    project_id INT NOT NULL DEFAULT 0,
    kind VARCHAR(32) CHARACTER SET ascii NOT NULL,
    name VARCHAR(80) NOT NULL,
    plan_id INT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    spec TEXT NOT NULL,
    state VARCHAR(20) CHARACTER SET ascii NOT NULL DEFAULT 'queued',
    artifact MEDIUMTEXT NULL,
    message VARCHAR(255) NULL,
    changed_by INT NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY service_name(user_id,project_id,kind,name),
    CONSTRAINT managed_service_plan FOREIGN KEY(plan_id) REFERENCES managed_service_plans(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS managed_service_jobs (
    service_id INT UNSIGNED PRIMARY KEY,
    revision INT UNSIGNED NOT NULL,
    attempt SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    lease CHAR(32) CHARACTER SET ascii NULL,
    available_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY service_due(available_at),
    CONSTRAINT managed_service_job FOREIGN KEY(service_id) REFERENCES managed_services(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO managed_service_plans(kind,code,title,vcpu,ram_mib,disk_gib)
VALUES ('load_balancer','standard','Standard',1,1024,10), ('load_balancer','plus','Plus',2,2048,20)
ON DUPLICATE KEY UPDATE code=VALUES(code);
