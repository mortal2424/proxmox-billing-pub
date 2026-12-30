CREATE TABLE IF NOT EXISTS finance_allocations (
 node_id INT NOT NULL, slot DATETIME NOT NULL, sampled_at DATETIME NOT NULL,
 cpu INT NOT NULL, cpu_max INT NOT NULL, ram BIGINT NOT NULL, ram_max BIGINT NOT NULL,
 disk BIGINT NULL, disk_max BIGINT NULL,
 PRIMARY KEY(node_id,slot), KEY sample_period(slot)
) ENGINE=InnoDB;
