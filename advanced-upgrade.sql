-- Select your existing database in phpMyAdmin. Then run install.php as Owner/MD to capture baseline revisions.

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
