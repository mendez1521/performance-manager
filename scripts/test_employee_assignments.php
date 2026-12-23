<?php
/** Integration checks use real MariaDB transactions; fixtures are always rolled back. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/boot.php';
function check_assignment_test($ok, $label) {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
$pdo = Database::getInstance()->getPdo();
$before = hash('sha256', json_encode(Database::query('SELECT * FROM employees ORDER BY id')));
try {
    $pdo->beginTransaction();
    $c = (int)Database::execute("INSERT INTO companies (name, status) VALUES ('Assignment regression fixture', 'active')");
    $c2 = (int)Database::execute("INSERT INTO companies (name, status) VALUES ('Other tenant fixture', 'active')");
    $role = Database::value("SELECT r.id FROM roles r JOIN role_permission rp ON rp.role_id = r.id JOIN permissions p ON p.id = rp.permission_id WHERE CONCAT(p.module,'.',p.name) IN ('usuarios.gestionar','empleados.editar') GROUP BY r.id HAVING COUNT(DISTINCT p.id) = 2 LIMIT 1");
    if (!$role) throw new RuntimeException('No suitable existing company admin role');
    $uid = (int)Database::execute("INSERT INTO users (company_id, role_id, name, email, password) VALUES (?,?,'Test','assignment-regression@example.invalid','disabled')", [$c, $role]);
    $_SESSION['user_id'] = $uid;
    $d = (int)Database::execute("INSERT INTO departments (company_id,name) VALUES (?,'Technology')", [$c]);
    $d2 = (int)Database::execute("INSERT INTO departments (company_id,name) VALUES (?,'Projects')", [$c]);
    $foreign = (int)Database::execute("INSERT INTO departments (company_id,name) VALUES (?,'Other tenant')", [$c2]);
    $emp = (int)Database::execute('INSERT INTO employees (company_id,user_id,department_id) VALUES (?,?,?)', [$c,$uid,$d]);
    Database::execute('UPDATE departments SET manager_id = ? WHERE id = ? AND company_id = ?', [$emp,$d,$c]);
    sync_primary_employee_assignment($emp, $c);
    $a = primary_employee_assignment($emp);
    check_assignment_test($a && $a['context_role'] === 'department_manager', 'Official manager is inferred without global role names');
    Database::execute('UPDATE departments SET manager_id = NULL WHERE id = ? AND company_id = ?', [$d,$c]);
    sync_department_assignment_manager($d, $c, $emp);
    check_assignment_test(primary_employee_assignment($emp)['context_role'] === 'member', 'Removing official manager removes contextual leadership');
    Database::execute('UPDATE departments SET manager_id = ? WHERE id = ? AND company_id = ?', [$emp,$d,$c]);
    sync_department_assignment_manager($d, $c);
    check_assignment_test(primary_employee_assignment($emp)['context_role'] === 'department_manager', 'Assigning official manager synchronizes contextual leadership');
    sync_primary_employee_assignment($emp, $c);
    check_assignment_test(count(employee_assignments($emp)) === 1, 'Synchronization is idempotent');
    $secondary = (int)Database::execute('INSERT INTO employee_assignments (company_id, employee_id, department_id, allocation_percent) VALUES (?,?,?,30)', [$c,$emp,$d2]);
    check_assignment_test(user_has_assignment($secondary), 'Ownership and active assignment');
    Database::execute("UPDATE employee_assignments SET status = 'inactive' WHERE id = ?", [$secondary]);
    check_assignment_test(!user_has_assignment($secondary), 'Inactive context rejected');
    Database::execute("UPDATE employee_assignments SET status = 'active', start_date = '2099-01-01' WHERE id = ?", [$secondary]);
    check_assignment_test(!user_has_assignment($secondary), 'Future context rejected');
    Database::execute('UPDATE employee_assignments SET start_date = NULL WHERE id = ?', [$secondary]);
    Database::execute('UPDATE employees SET department_id = ? WHERE id = ? AND company_id = ?', [$d2,$emp,$c]);
    sync_primary_employee_assignment($emp, $c);
    check_assignment_test(count(employee_assignments($emp)) === 2 && (float)employee_assignment($secondary)['allocation_percent'] === 30.0, 'Legacy user edit preserves secondary assignment');
    $rejected = false;
    try { validate_assignment_relations($c, $emp, $foreign, null, null); } catch (DomainException $e) { $rejected = true; }
    check_assignment_test($rejected, 'Foreign tenant department rejected');
    $rejected = false;
    try { Database::execute('UPDATE employee_assignments SET is_primary = 1 WHERE id = ?', [$secondary]); } catch (PDOException $e) { $rejected = true; }
    check_assignment_test($rejected, 'Database prevents two primary assignments');
    $position = (int)Database::execute("INSERT INTO positions (company_id,department_id,name) VALUES (?,?,'Developer')", [$c,$d2]);
    $supervisor = (int)Database::execute('INSERT INTO employees (company_id) VALUES (?)', [$c]);
    sync_primary_employee_assignment($supervisor, $c);
    Database::execute('UPDATE employee_assignments SET position_id = ?, supervisor_id = ? WHERE id = ?', [$position,$supervisor,$secondary]);
    set_primary_employee_assignment($secondary);
    check_assignment_test((int)primary_employee_assignment($emp)['id'] === $secondary, 'Primary assignment changes atomically');
    check_assignment_test((int)Database::value('SELECT department_id FROM employees WHERE id = ? AND company_id = ?', [$emp,$c]) === $d2, 'Legacy department mirrors primary');
    $legacy = Database::row('SELECT position_id, supervisor_id FROM employees WHERE id = ? AND company_id = ?', [$emp,$c]);
    check_assignment_test((int)$legacy['position_id'] === $position && (int)$legacy['supervisor_id'] === $supervisor, 'Legacy position and supervisor mirror primary');
    clear_employee_assignment_references($supervisor, $c);
    Database::execute('DELETE FROM employees WHERE id = ? AND company_id = ?', [$supervisor,$c]);
    check_assignment_test(primary_employee_assignment($emp)['supervisor_id'] === null && Database::value('SELECT supervisor_id FROM employees WHERE id = ? AND company_id = ?', [$emp,$c]) === null, 'Supervisor deletion preserves consistency');
    check_assignment_test($pdo->inTransaction(), 'Nested helper does not commit caller transaction');
    $otherEmp = (int)Database::execute('INSERT INTO employees (company_id) VALUES (?)', [$c2]);
    sync_primary_employee_assignment($otherEmp, $c2);
    $otherAssignment = Database::value('SELECT id FROM employee_assignments WHERE employee_id = ? AND company_id = ?', [$otherEmp,$c2]);
    check_assignment_test(employee_assignment($otherAssignment) === null && !user_has_assignment($otherAssignment), 'Foreign tenant assignment invisible');
    $rejected = false;
    try { set_primary_employee_assignment($otherAssignment); } catch (DomainException $e) { $rejected = $e->getCode() === 403; }
    check_assignment_test($rejected, 'Foreign tenant primary change rejected with 403');
    $empty = (int)Database::execute('INSERT INTO employees (company_id) VALUES (?)', [$c]);
    sync_primary_employee_assignment($empty, $c);
    check_assignment_test(primary_employee_assignment($empty)['department_id'] === null, 'Employee with nullable organizational fields supported');
    sync_department_assignment_manager($d, $c, $emp);
    Database::execute('UPDATE departments SET manager_id = NULL WHERE id = ? AND company_id = ?', [$d,$c]);
    sync_department_assignment_manager($d, $c, $emp);
    Database::execute('UPDATE employees SET department_id = NULL WHERE department_id = ? AND company_id = ?', [$d2,$c]);
    Database::execute('DELETE FROM departments WHERE id = ? AND company_id = ?', [$d2,$c]);
    check_assignment_test(primary_employee_assignment($emp)['department_id'] === null, 'Department deletion clears assignment via FK');
    $pdo->rollBack();
    check_assignment_test($before === hash('sha256', json_encode(Database::query('SELECT * FROM employees ORDER BY id'))), 'All fixture changes rolled back, existing employees unchanged');
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, 'FAIL: ' . $error->getMessage() . PHP_EOL);
    exit(1);
} finally {
    unset($_SESSION['user_id']);
}
