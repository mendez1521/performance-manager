-- Enlaces que pueden existir ya en instalaciones parcialmente actualizadas.
SET @pm_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='objectives' AND COLUMN_NAME='performance_goal_id')=0,
  'ALTER TABLE objectives ADD COLUMN performance_goal_id INT UNSIGNED NULL', 'SELECT 1');
PREPARE pm_stmt FROM @pm_sql; EXECUTE pm_stmt; DEALLOCATE PREPARE pm_stmt;
SET @pm_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='objectives' AND COLUMN_NAME='success_measure')=0,
  'ALTER TABLE objectives ADD COLUMN success_measure TEXT NULL', 'SELECT 1');
PREPARE pm_stmt FROM @pm_sql; EXECUTE pm_stmt; DEALLOCATE PREPARE pm_stmt;
SET @pm_sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='objectives' AND INDEX_NAME='obj_performance_goal')=0,
  'ALTER TABLE objectives ADD KEY obj_performance_goal (performance_goal_id)', 'SELECT 1');
PREPARE pm_stmt FROM @pm_sql; EXECUTE pm_stmt; DEALLOCATE PREPARE pm_stmt;
SET @pm_sql = IF((SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='objectives' AND CONSTRAINT_NAME='obj_performance_goal_fk')=0,
  'ALTER TABLE objectives ADD CONSTRAINT obj_performance_goal_fk FOREIGN KEY (performance_goal_id) REFERENCES performance_goals(id) ON DELETE SET NULL', 'SELECT 1');
PREPARE pm_stmt FROM @pm_sql; EXECUTE pm_stmt; DEALLOCATE PREPARE pm_stmt;

SET @pm_sql = IF((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='evaluations' AND COLUMN_NAME='cycle_id')=0,
  'ALTER TABLE evaluations ADD COLUMN cycle_id INT UNSIGNED NULL', 'SELECT 1');
PREPARE pm_stmt FROM @pm_sql; EXECUTE pm_stmt; DEALLOCATE PREPARE pm_stmt;
SET @pm_sql = IF((SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='evaluations' AND INDEX_NAME='ev_cycle')=0,
  'ALTER TABLE evaluations ADD KEY ev_cycle (company_id,cycle_id)', 'SELECT 1');
PREPARE pm_stmt FROM @pm_sql; EXECUTE pm_stmt; DEALLOCATE PREPARE pm_stmt;
SET @pm_sql = IF((SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='evaluations' AND CONSTRAINT_NAME='ev_cycle_fk')=0,
  'ALTER TABLE evaluations ADD CONSTRAINT ev_cycle_fk FOREIGN KEY (cycle_id) REFERENCES performance_cycles(id) ON DELETE SET NULL', 'SELECT 1');
PREPARE pm_stmt FROM @pm_sql; EXECUTE pm_stmt; DEALLOCATE PREPARE pm_stmt;
