CREATE TABLE IF NOT EXISTS finance_config (
 id TINYINT PRIMARY KEY, recipient ENUM('ip','company','npd','individual') NOT NULL DEFAULT 'ip',
 bank VARCHAR(100) NOT NULL DEFAULT '', mode ENUM('off','test','live') NOT NULL DEFAULT 'off'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
INSERT IGNORE INTO finance_config(id) VALUES(1);
CREATE TABLE IF NOT EXISTS finance_orders (
 id CHAR(32) PRIMARY KEY, user_id INT NOT NULL, provider VARCHAR(32) NOT NULL,
 merchant VARCHAR(64) NOT NULL, sandbox TINYINT NOT NULL, amount DECIMAL(10,2) NOT NULL,
 remote_id VARCHAR(64) NULL, state ENUM('new','pending','paid','canceled','review') DEFAULT 'new',
 payment_id INT NULL UNIQUE, created_at DATETIME DEFAULT CURRENT_TIMESTAMP, checked_at DATETIME NULL,
 UNIQUE KEY remote_payment (provider,merchant,remote_id), KEY queue(state,checked_at)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS finance_journal (
 id BIGINT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL,
 main_delta DECIMAL(20,6) NOT NULL, bonus_delta DECIMAL(20,6) NOT NULL,
 main_after DECIMAL(20,6) NOT NULL, bonus_after DECIMAL(20,6) NOT NULL,
 source VARCHAR(80) NOT NULL, created_at DATETIME(6) DEFAULT CURRENT_TIMESTAMP(6),
 KEY account(user_id,id)
) ENGINE=InnoDB;
CREATE TRIGGER IF NOT EXISTS hv_balance_change AFTER UPDATE ON users FOR EACH ROW
 INSERT INTO finance_journal(user_id,main_delta,bonus_delta,main_after,bonus_after,source)
 SELECT NEW.id,IFNULL(NEW.balance,0)-IFNULL(OLD.balance,0),IFNULL(NEW.bonus_balance,0)-IFNULL(OLD.bonus_balance,0),
 IFNULL(NEW.balance,0),IFNULL(NEW.bonus_balance,0),COALESCE(@hv_finance_source,'balance')
 FROM DUAL WHERE NOT (NEW.balance <=> OLD.balance AND NEW.bonus_balance <=> OLD.bonus_balance);
CREATE TRIGGER IF NOT EXISTS hv_balance_start AFTER INSERT ON users FOR EACH ROW
 INSERT INTO finance_journal(user_id,main_delta,bonus_delta,main_after,bonus_after,source)
 SELECT NEW.id,IFNULL(NEW.balance,0),IFNULL(NEW.bonus_balance,0),IFNULL(NEW.balance,0),IFNULL(NEW.bonus_balance,0),'registration'
 FROM DUAL WHERE IFNULL(NEW.balance,0)<>0 OR IFNULL(NEW.bonus_balance,0)<>0;
