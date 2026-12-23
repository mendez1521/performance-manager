-- Run once before installing the PHP files. Re-running keeps completed changes.
SET @pm_change_sql = IF(EXISTS(SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='users' AND column_name='must_change_password'), 'SELECT 1', 'ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 1');
PREPARE pm_change FROM @pm_change_sql;
EXECUTE pm_change;
DEALLOCATE PREPARE pm_change;
