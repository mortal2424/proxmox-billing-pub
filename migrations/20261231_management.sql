CREATE TABLE IF NOT EXISTS finance_events (
 id BIGINT AUTO_INCREMENT PRIMARY KEY,
 request_id CHAR(32) NOT NULL UNIQUE,
 node_id INT NOT NULL DEFAULT 0,
 booked DATE NOT NULL,
 kind ENUM('income','expense','profile') NOT NULL,
 amount DECIMAL(12,2) NOT NULL DEFAULT 0,
 note VARCHAR(180) NOT NULL DEFAULT '',
 parameters TEXT NULL,
 actor INT NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 void_actor INT NULL, void_at DATETIME NULL,
 INDEX period_events (booked,kind), INDEX profile_versions (kind,node_id,booked)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
