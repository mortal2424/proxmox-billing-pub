CREATE TABLE IF NOT EXISTS panel_payment_settings (id TINYINT PRIMARY KEY, configuration TEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
UPDATE panel_payment_settings SET configuration=JSON_REMOVE(configuration,'$.card_number','$.card_bank','$.card_recipient') WHERE JSON_VALID(configuration);
DROP TABLE IF EXISTS payment_info;
