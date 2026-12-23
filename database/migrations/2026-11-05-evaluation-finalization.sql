-- Revisión superior, reunión final y acciones de desarrollo del ciclo.
-- Ejecutar después de 2026-11-04-evaluation-cycle-review.sql.
CREATE TABLE IF NOT EXISTS evaluation_finalizations (
  evaluation_id INT UNSIGNED NOT NULL PRIMARY KEY,
  company_id INT UNSIGNED NOT NULL,
  manager_user_id INT UNSIGNED NOT NULL,
  reviewer_user_id INT UNSIGNED NULL,
  status ENUM('submitted','changes_requested','approved','meeting_recorded','employee_responded','closed') NOT NULL DEFAULT 'submitted',
  reviewer_comment TEXT NULL,
  reviewed_at DATETIME NULL,
  meeting_on DATE NULL,
  meeting_summary TEXT NULL,
  employee_comment TEXT NULL,
  employee_responded_at DATETIME NULL,
  manager_closed_at DATETIME NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY ef_company_status (company_id,status),
  KEY ef_reviewer (company_id,reviewer_user_id,status),
  CONSTRAINT ef_evaluation_fk FOREIGN KEY (evaluation_id) REFERENCES evaluations(id) ON DELETE CASCADE,
  CONSTRAINT ef_company_fk FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT ef_manager_fk FOREIGN KEY (manager_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT ef_reviewer_fk FOREIGN KEY (reviewer_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS evaluation_development_actions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id INT UNSIGNED NOT NULL,
  evaluation_id INT UNSIGNED NOT NULL,
  assignment_id INT UNSIGNED NOT NULL,
  employee_id INT UNSIGNED NOT NULL,
  title VARCHAR(200) NOT NULL,
  category ENUM('tecnica','conductual','liderazgo','resultados') NOT NULL,
  responsible_user_id INT UNSIGNED NOT NULL,
  due_on DATE NOT NULL,
  status ENUM('planificada','en_progreso','completada') NOT NULL DEFAULT 'planificada',
  progress_note TEXT NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY eda_employee (company_id,employee_id,status),
  KEY eda_evaluation (company_id,evaluation_id),
  CONSTRAINT eda_company_fk FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT eda_evaluation_fk FOREIGN KEY (evaluation_id) REFERENCES evaluations(id) ON DELETE CASCADE,
  CONSTRAINT eda_assignment_fk FOREIGN KEY (assignment_id) REFERENCES employee_assignments(id) ON DELETE CASCADE,
  CONSTRAINT eda_employee_fk FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
  CONSTRAINT eda_responsible_fk FOREIGN KEY (responsible_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT eda_creator_fk FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
