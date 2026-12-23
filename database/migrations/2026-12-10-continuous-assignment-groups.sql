-- Each task in an ongoing deliverable may be required or optional.
-- Safe to import again: the column is added only when missing.
SET @pm_required_exists = (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE()
    AND table_name = 'continuous_deliverable_tasks'
    AND column_name = 'is_required'
);
SET @pm_required_sql = IF(
  @pm_required_exists = 0,
  'ALTER TABLE continuous_deliverable_tasks ADD COLUMN is_required TINYINT(1) NOT NULL DEFAULT 1 AFTER task_id',
  'SELECT 1'
);
PREPARE pm_required_stmt FROM @pm_required_sql;
EXECUTE pm_required_stmt;
DEALLOCATE PREPARE pm_required_stmt;
