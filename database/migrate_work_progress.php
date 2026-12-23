<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/boot.php';
Database::execute("CREATE TABLE IF NOT EXISTS work_progress (
    company_id INT NOT NULL,
    employee_id INT NOT NULL,
    resource_type VARCHAR(20) NOT NULL,
    resource_id INT NOT NULL,
    progress TINYINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (company_id, employee_id, resource_type, resource_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "Work progress schema ready\n";
