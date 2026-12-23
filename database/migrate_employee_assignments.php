<?php
/** CLI only; safe to repeat. Run with application writes paused. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/boot.php';

try {
    $employees = Database::query('SELECT * FROM employees ORDER BY company_id, id');
    foreach ($employees as $emp) {
        validate_assignment_relations($emp['company_id'], $emp['id'], $emp['department_id'], $emp['position_id'], $emp['supervisor_id']);
    }
    $invalidManagers = Database::value('SELECT COUNT(*) FROM departments d LEFT JOIN employees e ON e.id = d.manager_id AND e.company_id = d.company_id WHERE d.manager_id IS NOT NULL AND e.id IS NULL');
    if ($invalidManagers) throw new RuntimeException('Hay managers inválidos o de otra empresa. Corregir antes de migrar.');
    Database::getInstance()->getPdo()->exec(file_get_contents(__DIR__ . '/employee_assignments.sql'));
    $created = 0;
    assignment_transaction(function () use ($employees, &$created) {
        foreach ($employees as $emp) {
            Database::row('SELECT id FROM employees WHERE id = ? AND company_id = ? FOR UPDATE', [$emp['id'], $emp['company_id']]);
            if (Database::value('SELECT id FROM employee_assignments WHERE employee_id = ? LIMIT 1', [$emp['id']])) continue;
            sync_primary_employee_assignment($emp['id'], $emp['company_id']);
            $created++;
        }
    });
    echo "OK: $created asignaciones principales creadas. Datos anteriores conservados.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Migración detenida: ' . $error->getMessage() . "\n");
    exit(1);
}
