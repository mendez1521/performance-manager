CREATE TABLE IF NOT EXISTS employee_job_profile_versions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    profile_id INT UNSIGNED NOT NULL,
    assignment_id INT UNSIGNED NOT NULL,
    snapshot_json LONGTEXT NOT NULL,
    changed_by INT UNSIGNED NOT NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ejpv_profile (profile_id, changed_at),
    FOREIGN KEY (profile_id) REFERENCES employee_job_profiles(id) ON DELETE CASCADE,
    FOREIGN KEY (assignment_id) REFERENCES employee_assignments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS performance_checkin_reminders (
    company_id INT UNSIGNED NOT NULL,
    cycle_id INT UNSIGNED NOT NULL,
    assignment_id INT UNSIGNED NOT NULL,
    due_on DATE NOT NULL,
    sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (company_id, cycle_id, assignment_id, due_on),
    FOREIGN KEY (cycle_id) REFERENCES performance_cycles(id) ON DELETE CASCADE,
    FOREIGN KEY (assignment_id) REFERENCES employee_assignments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS employee_job_profile_reviews (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id INT UNSIGNED NOT NULL,
    profile_id INT UNSIGNED NOT NULL,
    assignment_id INT UNSIGNED NOT NULL,
    reviewed_by INT UNSIGNED NOT NULL,
    reviewed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    next_review_on DATE NOT NULL,
    employee_acknowledged_at DATETIME NULL,
    employee_comment TEXT NULL,
    snapshot_json LONGTEXT NOT NULL,
    KEY ejpr_assignment (company_id, assignment_id, reviewed_at),
    FOREIGN KEY (profile_id) REFERENCES employee_job_profiles(id) ON DELETE CASCADE,
    FOREIGN KEY (assignment_id) REFERENCES employee_assignments(id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
