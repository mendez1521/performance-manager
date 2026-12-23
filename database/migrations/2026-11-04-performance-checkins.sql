-- Seguimientos de desempeño por empleado, asignación y período.
-- Se puede ejecutar después de 2026-11-04-performance-planning.sql.
CREATE TABLE IF NOT EXISTS performance_checkins (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id INT UNSIGNED NOT NULL,
  cycle_id INT UNSIGNED NOT NULL,
  assignment_id INT UNSIGNED NOT NULL,
  employee_id INT UNSIGNED NOT NULL,
  manager_user_id INT UNSIGNED NOT NULL,
  held_on DATE NOT NULL,
  achievements TEXT NULL,
  obstacles TEXT NULL,
  agreements TEXT NOT NULL,
  next_steps TEXT NULL,
  next_date DATE NULL,
  employee_comment TEXT NULL,
  acknowledged_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY pck_company_cycle (company_id,cycle_id,held_on),
  KEY pck_employee (company_id,employee_id,assignment_id),
  CONSTRAINT pck_company_fk FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT pck_cycle_fk FOREIGN KEY (cycle_id) REFERENCES performance_cycles(id) ON DELETE CASCADE,
  CONSTRAINT pck_assignment_fk FOREIGN KEY (assignment_id) REFERENCES employee_assignments(id) ON DELETE CASCADE,
  CONSTRAINT pck_employee_fk FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
  CONSTRAINT pck_manager_fk FOREIGN KEY (manager_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
