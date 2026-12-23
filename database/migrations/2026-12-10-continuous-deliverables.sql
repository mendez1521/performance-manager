-- Entregable principal vigente; las tareas conservan su entrega y revisión existentes.
CREATE TABLE IF NOT EXISTS continuous_deliverables (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 company_id INT UNSIGNED NOT NULL,
 employee_id INT UNSIGNED NOT NULL,
 assignment_id INT UNSIGNED NULL,
 title VARCHAR(150) NOT NULL,
 description TEXT NULL,
 created_by INT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 UNIQUE KEY uq_continuous_owner (company_id,employee_id),
 KEY idx_continuous_assignment (assignment_id),
 FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
 FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS continuous_deliverable_tasks (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 company_id INT UNSIGNED NOT NULL,
 continuous_deliverable_id INT UNSIGNED NOT NULL,
 task_id INT UNSIGNED NOT NULL,
 linked_by INT UNSIGNED NOT NULL,
 linked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_continuous_task (company_id,task_id),
 KEY idx_continuous_parent (continuous_deliverable_id),
 FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
 FOREIGN KEY (continuous_deliverable_id) REFERENCES continuous_deliverables(id) ON DELETE CASCADE,
 FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
