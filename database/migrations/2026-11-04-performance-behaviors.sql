-- Expectativas de comportamiento por empleado, asignación y período.
-- Ejecutar después de ACTUALIZAR_PLAN_DESEMPENO.sql.
CREATE TABLE IF NOT EXISTS performance_behaviors (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id INT UNSIGNED NOT NULL,
  cycle_id INT UNSIGNED NOT NULL,
  assignment_id INT UNSIGNED NOT NULL,
  employee_id INT UNSIGNED NOT NULL,
  competency_id INT UNSIGNED NULL,
  title VARCHAR(150) NOT NULL,
  expectation TEXT NOT NULL,
  importance_reason TEXT NULL,
  employee_decision ENUM('pendiente','aceptado','revisar') NOT NULL DEFAULT 'pendiente',
  employee_comment TEXT NULL,
  responded_at DATETIME NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY pb_cycle_employee (company_id,cycle_id,employee_id,assignment_id),
  KEY pb_competency (competency_id),
  CONSTRAINT pb_company_fk FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT pb_cycle_fk FOREIGN KEY (cycle_id) REFERENCES performance_cycles(id) ON DELETE CASCADE,
  CONSTRAINT pb_assignment_fk FOREIGN KEY (assignment_id) REFERENCES employee_assignments(id) ON DELETE CASCADE,
  CONSTRAINT pb_employee_fk FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
  CONSTRAINT pb_competency_fk FOREIGN KEY (competency_id) REFERENCES competencies(id) ON DELETE SET NULL,
  CONSTRAINT pb_creator_fk FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
