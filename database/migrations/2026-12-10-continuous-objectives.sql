-- Objectives can be associated with an ongoing deliverable independently of tasks.
CREATE TABLE IF NOT EXISTS continuous_deliverable_objectives (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 company_id INT UNSIGNED NOT NULL,
 continuous_deliverable_id INT UNSIGNED NOT NULL,
 objective_id INT UNSIGNED NOT NULL,
 linked_by INT UNSIGNED NOT NULL,
 linked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_continuous_objective (company_id, objective_id),
 KEY idx_continuous_objective_parent (continuous_deliverable_id),
 FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
 FOREIGN KEY (continuous_deliverable_id) REFERENCES continuous_deliverables(id) ON DELETE CASCADE,
 FOREIGN KEY (objective_id) REFERENCES objectives(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
