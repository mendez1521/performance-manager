-- Vincula evaluaciones al ciclo de desempeño y guarda la revisión documentada.
-- Ejecutar una sola vez después de las migraciones de plan y comportamientos.
ALTER TABLE evaluations
  ADD COLUMN cycle_id INT UNSIGNED NULL,
  ADD KEY ev_cycle (company_id,cycle_id),
  ADD CONSTRAINT ev_cycle_fk FOREIGN KEY (cycle_id) REFERENCES performance_cycles(id) ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS evaluation_cycle_reviews (
  evaluation_id INT UNSIGNED NOT NULL PRIMARY KEY,
  company_id INT UNSIGNED NOT NULL,
  results_summary TEXT NOT NULL,
  behavior_summary TEXT NOT NULL,
  development_actions TEXT NOT NULL,
  manager_notes TEXT NULL,
  updated_by INT UNSIGNED NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY ecr_company (company_id),
  CONSTRAINT ecr_evaluation_fk FOREIGN KEY (evaluation_id) REFERENCES evaluations(id) ON DELETE CASCADE,
  CONSTRAINT ecr_company_fk FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
  CONSTRAINT ecr_editor_fk FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS evaluation_behavior_reviews (
  evaluation_id INT UNSIGNED NOT NULL,
  behavior_id INT UNSIGNED NOT NULL,
  behavior_title VARCHAR(150) NOT NULL,
  expectation_snapshot TEXT NOT NULL,
  rating ENUM('sobresaliente','satisfactorio','por_mejorar') NOT NULL,
  evidence TEXT NOT NULL,
  PRIMARY KEY (evaluation_id,behavior_id),
  CONSTRAINT ebr_evaluation_fk FOREIGN KEY (evaluation_id) REFERENCES evaluations(id) ON DELETE CASCADE,
  CONSTRAINT ebr_behavior_fk FOREIGN KEY (behavior_id) REFERENCES performance_behaviors(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
