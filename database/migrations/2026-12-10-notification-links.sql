-- Keep the destination of each in-app notification.
-- Safe to run again: the column is added only when it is missing.
SET @pm_notification_link_exists = (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE()
    AND table_name = 'notifications'
    AND column_name = 'target_url'
);
SET @pm_notification_link_sql = IF(
  @pm_notification_link_exists = 0,
  'ALTER TABLE notifications ADD COLUMN target_url VARCHAR(255) NULL AFTER icon',
  'SELECT 1'
);
PREPARE pm_notification_link_stmt FROM @pm_notification_link_sql;
EXECUTE pm_notification_link_stmt;
DEALLOCATE PREPARE pm_notification_link_stmt;
