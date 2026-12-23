-- Perfiles individuales por asignación vigente. No modifica los perfiles
-- generales de job_profiles ni los datos existentes de empleados.
CREATE TABLE IF NOT EXISTS employee_job_profiles (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    employee_id INT UNSIGNED NOT NULL,
    assignment_id INT UNSIGNED NOT NULL,
    position_id INT UNSIGNED NULL,
    general_purpose TEXT NULL,
    key_responsibilities TEXT NULL,
    key_deliverables TEXT NULL,
    core_competencies TEXT NULL,
    leadership_competencies TEXT NULL,
    performance_indicators TEXT NULL,
    updated_by INT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY ejp_assignment (assignment_id),
    KEY ejp_company_employee (company_id, employee_id),
    CONSTRAINT ejp_company_fk FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
    CONSTRAINT ejp_employee_fk FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE,
    CONSTRAINT ejp_assignment_fk FOREIGN KEY (assignment_id) REFERENCES employee_assignments(id) ON DELETE CASCADE,
    CONSTRAINT ejp_position_fk FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE SET NULL,
    CONSTRAINT ejp_editor_fk FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
