-- Acuerdo del plan individual y revisión previa por un nivel superior.
-- Ejecutar después de 2026-11-04-performance-planning.sql.
CREATE TABLE IF NOT EXISTS performance_plan_agreements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id INT UNSIGNED NOT NULL,
  cycle_id INT UNSIGNED NOT NULL,
  assignment_id INT UNSIGNED NOT NULL,
  employee_id INT UNSIGNED NOT NULL,
  manager_user_id INT UNSIGNED NOT NULL,
  reviewer_user_id INT UNSIGNED NULL,
  plan_summary TEXT NOT NULL,
  success_measures TEXT NOT NULL,
  status ENUM('submitted','changes_requested','approved','acknowledged') NOT NULL DEFAULT 'submitted',
  reviewer_comment TEXT NULL,
  employee_comment TEXT NULL,
  submitted_at DATETIME NOT NULL,
  reviewed_at DATETIME NULL,
  acknowledged_at DATETIME NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY ppa_assignment_cycle (company_id,cycle_id,assignment_id),
  KEY ppa_employee (company_id,employee_id),
  KEY ppa_reviewer (company_id,reviewer_user_id,status),
  CONSTRAINT ppa_company_fk FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT ppa_cycle_fk FOREIGN KEY (cycle_id) REFERENCES performance_cycles(id) ON DELETE CASCADE,
  CONSTRAINT ppa_assignment_fk FOREIGN KEY (assignment_id) REFERENCES employee_assignments(id) ON DELETE CASCADE,
  CONSTRAINT ppa_employee_fk FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
  CONSTRAINT ppa_manager_fk FOREIGN KEY (manager_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT ppa_reviewer_fk FOREIGN KEY (reviewer_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
