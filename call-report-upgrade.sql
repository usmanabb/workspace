-- Select your existing database in phpMyAdmin before importing.
SET @dt_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='call_reports' AND COLUMN_NAME='created_by');
SET @dt_sql = IF(@dt_exists=0, 'ALTER TABLE `call_reports` ADD COLUMN created_by INT UNSIGNED NULL', 'SELECT 1');
PREPARE dt_statement FROM @dt_sql;
EXECUTE dt_statement;
DEALLOCATE PREPARE dt_statement;
UPDATE call_reports SET created_by=(SELECT id FROM auth_users WHERE role='owner' ORDER BY id LIMIT 1) WHERE created_by IS NULL;
