-- Primera etapa del ciclo de desempeño: períodos y metas alineadas.
-- Ejecutar una vez sobre la base existente antes de subir los archivos PHP.
CREATE TABLE IF NOT EXISTS performance_cycles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  starts_on DATE NOT NULL,
  ends_on DATE NOT NULL,
  status ENUM('borrador','activo','cerrado') NOT NULL DEFAULT 'borrador',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY pc_company (company_id, status),
  CONSTRAINT pc_company_fk FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS performance_goals (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  company_id INT UNSIGNED NOT NULL,
  cycle_id INT UNSIGNED NOT NULL,
  department_id INT UNSIGNED NULL,
  parent_goal_id INT UNSIGNED NULL,
  title VARCHAR(150) NOT NULL,
  description TEXT NULL,
  success_measure TEXT NULL,
  due_date DATE NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY pg_cycle (company_id, cycle_id, department_id),
  CONSTRAINT pg_company_fk FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT pg_cycle_fk FOREIGN KEY (cycle_id) REFERENCES performance_cycles(id) ON DELETE CASCADE,
  CONSTRAINT pg_department_fk FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
  CONSTRAINT pg_parent_fk FOREIGN KEY (parent_goal_id) REFERENCES performance_goals(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE objectives
  ADD COLUMN performance_goal_id INT UNSIGNED NULL,
  ADD COLUMN success_measure TEXT NULL,
  ADD KEY obj_performance_goal (performance_goal_id),
  ADD CONSTRAINT obj_performance_goal_fk FOREIGN KEY (performance_goal_id) REFERENCES performance_goals(id) ON DELETE SET NULL;
