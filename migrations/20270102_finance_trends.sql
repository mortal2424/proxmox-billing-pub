CREATE TABLE IF NOT EXISTS finance_tariff_samples (
 slot DATETIME NOT NULL, tariff_id INT NOT NULL, name VARCHAR(100) NOT NULL,
 vm_type VARCHAR(8) NOT NULL, cpu INT NOT NULL, ram INT NOT NULL, disk INT NOT NULL, price DECIMAL(10,2) NOT NULL,
 PRIMARY KEY(tariff_id,slot), INDEX sample_time(slot)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
