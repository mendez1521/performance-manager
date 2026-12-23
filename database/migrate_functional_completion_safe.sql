-- Actualización reparable para una base existente. Puede ejecutarse de nuevo
-- si una importación anterior quedó a medias. No elimina registros.
-- Selecciona primero la base de Performance Manager en phpMyAdmin.

SET @pm_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'departments' AND column_name = 'parent_id') = 0,
  'ALTER TABLE departments ADD COLUMN parent_id INT UNSIGNED NULL AFTER manager_id', 'SELECT 1');
PREPARE pm_stmt FROM @pm_sql; EXECUTE pm_stmt; DEALLOCATE PREPARE pm_stmt;

SET @pm_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'departments' AND column_name = 'is_active') = 0,
  'ALTER TABLE departments ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER description', 'SELECT 1');
PREPARE pm_stmt FROM @pm_sql; EXECUTE pm_stmt; DEALLOCATE PREPARE pm_stmt;

SET @pm_sql = IF(
  (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'departments' AND index_name = 'idx_departments_parent') = 0,
  'ALTER TABLE departments ADD KEY idx_departments_parent (parent_id)', 'SELECT 1');
PREPARE pm_stmt FROM @pm_sql; EXECUTE pm_stmt; DEALLOCATE PREPARE pm_stmt;

SET @pm_sql = IF(
  (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'departments' AND index_name = 'idx_departments_active') = 0,
  'ALTER TABLE departments ADD KEY idx_departments_active (company_id, is_active)', 'SELECT 1');
PREPARE pm_stmt FROM @pm_sql; EXECUTE pm_stmt; DEALLOCATE PREPARE pm_stmt;

SET @pm_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'evaluations' AND column_name = 'completed_at') = 0,
  'ALTER TABLE evaluations ADD COLUMN completed_at DATETIME NULL AFTER status', 'SELECT 1');
PREPARE pm_stmt FROM @pm_sql; EXECUTE pm_stmt; DEALLOCATE PREPARE pm_stmt;

SET @pm_sql = IF(
  (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'evaluations' AND index_name = 'idx_evaluation_completed') = 0,
  'ALTER TABLE evaluations ADD KEY idx_evaluation_completed (company_id, completed_at)', 'SELECT 1');
PREPARE pm_stmt FROM @pm_sql; EXECUTE pm_stmt; DEALLOCATE PREPARE pm_stmt;

UPDATE evaluations ev
SET completed_at = (
  SELECT MAX(a.created_at) FROM audit_log a
  WHERE a.company_id = ev.company_id AND a.action = 'evaluation.set_score'
    AND a.detail LIKE CONCAT('#', ev.id, ' %')
)
WHERE ev.status = 'completada' AND ev.completed_at IS NULL;

CREATE TABLE IF NOT EXISTS job_profile_versions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id INT UNSIGNED NOT NULL,
  profile_id INT UNSIGNED NOT NULL,
  position_id INT UNSIGNED NOT NULL,
  version_number INT UNSIGNED NOT NULL,
  snapshot_json LONGTEXT NOT NULL,
  changed_by INT UNSIGNED NULL,
  changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_profile_version (profile_id, version_number),
  KEY idx_profile_company (company_id, position_id),
  FOREIGN KEY (profile_id) REFERENCES job_profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS evaluation_acknowledgements (
  evaluation_id INT UNSIGNED NOT NULL PRIMARY KEY,
  company_id INT UNSIGNED NOT NULL,
  employee_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  acknowledged_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_eval_ack_company (company_id, employee_id),
  FOREIGN KEY (evaluation_id) REFERENCES evaluations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS evaluation_versions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id INT UNSIGNED NOT NULL,
  evaluation_id INT UNSIGNED NOT NULL,
  snapshot_json LONGTEXT NOT NULL,
  change_reason VARCHAR(30) NOT NULL,
  changed_by INT UNSIGNED NULL,
  changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_evaluation_versions (company_id, evaluation_id, id),
  FOREIGN KEY (evaluation_id) REFERENCES evaluations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
