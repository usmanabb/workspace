-- Import into your existing dt_quotations database. Preserves all saved quotations.

CREATE TABLE IF NOT EXISTS vendors (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 company VARCHAR(200) NOT NULL,
 contact VARCHAR(200) NOT NULL DEFAULT '',
 phone VARCHAR(100) NOT NULL DEFAULT '',
 whatsapp VARCHAR(100) NOT NULL DEFAULT '',
 email VARCHAR(200) NOT NULL DEFAULT '',
 address TEXT NOT NULL,
 category VARCHAR(200) NOT NULL DEFAULT '',
 trn VARCHAR(100) NOT NULL DEFAULT '',
 terms LONGTEXT NOT NULL,
 notes TEXT NOT NULL,
 active TINYINT NOT NULL DEFAULT 1,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS vendor_quotes (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 vendor_id INT UNSIGNED NOT NULL,
 number VARCHAR(120) NOT NULL,
 quote_date DATE NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'Received',
 currency VARCHAR(3) NOT NULL DEFAULT 'AED',
 total DECIMAL(15,2) NOT NULL,
 payload LONGTEXT NOT NULL,
 version INT NOT NULL DEFAULT 1,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY vendor_quote_number(vendor_id,number),
 FOREIGN KEY (vendor_id) REFERENCES vendors(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS vendor_payments (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 quote_id INT UNSIGNED NOT NULL,
 stage VARCHAR(20) NOT NULL,
 amount DECIMAL(15,2) NOT NULL,
 paid_date DATE NOT NULL,
 reference VARCHAR(200) NOT NULL DEFAULT '',
 notes TEXT NOT NULL,
 voided TINYINT NOT NULL DEFAULT 0,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (quote_id) REFERENCES vendor_quotes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS call_reports (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 created_by INT UNSIGNED NULL,
 vendor_id INT UNSIGNED NULL,
 call_date DATE NOT NULL,
 call_time VARCHAR(5) NOT NULL DEFAULT '',
 company VARCHAR(200) NOT NULL,
 contact VARCHAR(200) NOT NULL DEFAULT '',
 phone VARCHAR(100) NOT NULL DEFAULT '',
 email VARCHAR(200) NOT NULL DEFAULT '',
 location VARCHAR(200) NOT NULL DEFAULT '',
 channel VARCHAR(20) NOT NULL DEFAULT 'Phone',
 purpose TEXT NOT NULL,
 reply TEXT NOT NULL,
 outcome VARCHAR(40) NOT NULL DEFAULT 'Contacted',
 followup_required TINYINT NOT NULL DEFAULT 0,
 followup_date DATE NULL,
 followup_notes TEXT NOT NULL,
 followup_status VARCHAR(20) NOT NULL DEFAULT 'Open',
 owner VARCHAR(200) NOT NULL DEFAULT '',
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX followup_index(followup_required,followup_status,followup_date),
 FOREIGN KEY (vendor_id) REFERENCES vendors(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS auth_users (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 username VARCHAR(100) NOT NULL UNIQUE,
 display_name VARCHAR(200) NOT NULL,
 password_hash VARCHAR(255) NOT NULL,
 role VARCHAR(10) NOT NULL DEFAULT 'staff',
 active TINYINT NOT NULL DEFAULT 1,
 session_version INT NOT NULL DEFAULT 1,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS auth_attempts (
 attempt_key VARCHAR(64) PRIMARY KEY,
 failures INT NOT NULL DEFAULT 0,
 window_started BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS auth_setup (id TINYINT PRIMARY KEY) ENGINE=InnoDB;
INSERT IGNORE INTO auth_setup(id) VALUES(1);
SET @dt_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='quotations' AND COLUMN_NAME='created_by');
SET @dt_sql = IF(@dt_exists=0, 'ALTER TABLE `quotations` ADD COLUMN created_by INT UNSIGNED NULL', 'SELECT 1');
PREPARE dt_statement FROM @dt_sql;
EXECUTE dt_statement;
DEALLOCATE PREPARE dt_statement;
SET @dt_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='vendor_quotes' AND COLUMN_NAME='created_by');
SET @dt_sql = IF(@dt_exists=0, 'ALTER TABLE `vendor_quotes` ADD COLUMN created_by INT UNSIGNED NULL', 'SELECT 1');
PREPARE dt_statement FROM @dt_sql;
EXECUTE dt_statement;
DEALLOCATE PREPARE dt_statement;
SET @dt_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='call_reports' AND COLUMN_NAME='created_by');
SET @dt_sql = IF(@dt_exists=0, 'ALTER TABLE `call_reports` ADD COLUMN created_by INT UNSIGNED NULL', 'SELECT 1');
PREPARE dt_statement FROM @dt_sql;
EXECUTE dt_statement;
DEALLOCATE PREPARE dt_statement;

CREATE TABLE IF NOT EXISTS customers (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 created_by INT UNSIGNED NOT NULL,
 company VARCHAR(200) NOT NULL,
 contact VARCHAR(200) NOT NULL DEFAULT '',
 phone VARCHAR(100) NOT NULL DEFAULT '',
 whatsapp VARCHAR(100) NOT NULL DEFAULT '',
 email VARCHAR(200) NOT NULL DEFAULT '',
 address TEXT NOT NULL,
 emirate VARCHAR(100) NOT NULL DEFAULT '',
 industry VARCHAR(200) NOT NULL DEFAULT '',
 trn VARCHAR(100) NOT NULL DEFAULT '',
 stage VARCHAR(40) NOT NULL DEFAULT 'Prospect',
 requirement TEXT NOT NULL,
 notes TEXT NOT NULL,
 version INT NOT NULL DEFAULT 1,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS quotation_revisions (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 quote_id INT UNSIGNED NOT NULL,
 revision_no INT NOT NULL,
 payload LONGTEXT NOT NULL,
 total DECIMAL(15,2) NOT NULL,
 actor_id INT UNSIGNED NULL,
 note VARCHAR(1000) NOT NULL DEFAULT '',
 recorded_at DATETIME NOT NULL,
 UNIQUE KEY quote_revision(quote_id,revision_no),
 FOREIGN KEY (quote_id) REFERENCES quotations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS activity_log (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 actor_id INT UNSIGNED NULL,
 entity VARCHAR(30) NOT NULL,
 record_id INT UNSIGNED NOT NULL,
 action VARCHAR(40) NOT NULL,
 before_data LONGTEXT NULL,
 after_data LONGTEXT NULL,
 recorded_at DATETIME NOT NULL,
 INDEX event_record(entity,record_id),
 INDEX event_time(recorded_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
SET @dt_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='quotations' AND COLUMN_NAME='customer_id');
SET @dt_sql = IF(@dt_exists=0, 'ALTER TABLE `quotations` ADD COLUMN `customer_id` INT UNSIGNED NULL', 'SELECT 1');
PREPARE dt_statement FROM @dt_sql;
EXECUTE dt_statement;
DEALLOCATE PREPARE dt_statement;
SET @dt_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='quotations' AND COLUMN_NAME='revision_no');
SET @dt_sql = IF(@dt_exists=0, 'ALTER TABLE `quotations` ADD COLUMN `revision_no` INT NOT NULL DEFAULT 1', 'SELECT 1');
PREPARE dt_statement FROM @dt_sql;
EXECUTE dt_statement;
DEALLOCATE PREPARE dt_statement;
SET @dt_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='call_reports' AND COLUMN_NAME='customer_id');
SET @dt_sql = IF(@dt_exists=0, 'ALTER TABLE `call_reports` ADD COLUMN `customer_id` INT UNSIGNED NULL', 'SELECT 1');
PREPARE dt_statement FROM @dt_sql;
EXECUTE dt_statement;
DEALLOCATE PREPARE dt_statement;
