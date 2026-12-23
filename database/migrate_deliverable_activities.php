<?php
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/boot.php';
Database::execute("CREATE TABLE IF NOT EXISTS deliverable_activities (
 id INT AUTO_INCREMENT PRIMARY KEY, company_id INT NOT NULL, deliverable_id INT NOT NULL,
 resource_type VARCHAR(20) NOT NULL, resource_id INT NOT NULL,
 UNIQUE KEY unique_activity (company_id,deliverable_id,resource_type,resource_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
echo "Deliverable activities schema ready\n";
