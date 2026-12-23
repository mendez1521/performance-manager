<?php
/** Read-only preflight and postflight, including a hash of ALL existing employee fields. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/boot.php';
$employees = Database::query('SELECT * FROM employees ORDER BY id');
echo 'Employees: ' . count($employees) . PHP_EOL;
echo 'Employee snapshot SHA256: ' . hash('sha256', json_encode($employees)) . PHP_EOL;
echo 'Assignments table: ' . (assignments_available() ? 'yes' : 'no') . PHP_EOL;
if (assignments_available()) {
    $missing = Database::value('SELECT COUNT(*) FROM employees e LEFT JOIN employee_assignments a ON a.employee_id = e.id AND a.company_id = e.company_id AND a.is_primary = 1 WHERE a.id IS NULL');
    $different = Database::value('SELECT COUNT(*) FROM employees e JOIN employee_assignments a ON a.employee_id = e.id AND a.company_id = e.company_id AND a.is_primary = 1 WHERE NOT (e.department_id <=> a.department_id) OR NOT (e.position_id <=> a.position_id) OR NOT (e.supervisor_id <=> a.supervisor_id)');
    echo "Missing primary: $missing; differences: $different\n";
    echo 'Assignments: ' . Database::value('SELECT COUNT(*) FROM employee_assignments') . PHP_EOL;
    if ($missing || $different) exit(1);
}
