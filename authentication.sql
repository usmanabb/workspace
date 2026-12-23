-- Select your existing database in phpMyAdmin before importing.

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
