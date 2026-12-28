<?php
/** Permission-switch regression test; uses fixtures and does not need MySQL. */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

final class Database {
    public static function tableExists($table) { return in_array($table, ['employee_assignments', 'employee_job_profiles'], true); }

    public static function value($sql, $params = []) {
        if (str_contains($sql, 'SELECT a.id FROM employee_assignments a WHERE a.company_id=')) return 10;
        if (str_contains($sql, 'SELECT level FROM roles WHERE id')) return [1 => 0, 4 => 4][(int)$params[0]] ?? 0;
        if (str_contains($sql, 'SELECT level FROM roles WHERE name')) return ['employee' => 0, 'department_manager' => 3, 'project_leader' => 2][$params[0]] ?? 0;
        if (str_contains($sql, 'SELECT id FROM roles WHERE name')) return ['employee' => 1, 'department_manager' => 2, 'project_leader' => 3][$params[0]] ?? 0;
        if (str_contains($sql, 'SELECT id FROM roles WHERE id = ? AND is_company = 1')) return in_array((int)$params[0], [1, 2, 3, 4], true) ? (int)$params[0] : 0;
        if (str_contains($sql, 'SELECT id FROM employees WHERE user_id')) return in_array((int)$params[0], [100, 101], true) ? 200 : 0;
        if (str_contains($sql, 'SELECT id FROM departments WHERE id')) return (int)$params[0];
        return null;
    }

    public static function query($sql, $params = []) {
        if (str_contains($sql, 'FROM employee_assignments a JOIN employees')) {
            return [
                ['id' => 10, 'company_id' => 1, 'employee_id' => 200, 'department_id' => 10, 'context_role' => 'member', 'is_primary' => 1],
                ['id' => 20, 'company_id' => 1, 'employee_id' => 200, 'department_id' => 20, 'context_role' => 'department_manager', 'is_primary' => 0],
                ['id' => 30, 'company_id' => 1, 'employee_id' => 200, 'department_id' => 30, 'context_role' => 'project_leader', 'is_primary' => 0],
                ['id' => 40, 'company_id' => 1, 'employee_id' => 200, 'department_id' => 40, 'context_role' => 'member', 'is_primary' => 0],
            ];
        }
        if (str_contains($sql, 'FROM role_permission rp')) {
            $permissions = [
                1 => [['module' => 'dashboard', 'name' => 'ver'], ['module' => 'tareas', 'name' => 'ver']],
                2 => [['module' => 'dashboard', 'name' => 'ver'], ['module' => 'tareas', 'name' => 'crear'], ['module' => 'empleados', 'name' => 'ver'], ['module' => 'empleados', 'name' => 'editar']],
                3 => [['module' => 'dashboard', 'name' => 'ver'], ['module' => 'tareas', 'name' => 'crear']],
                4 => [['module' => 'dashboard', 'name' => 'ver'], ['module' => 'usuarios', 'name' => 'ver'], ['module' => 'puestos', 'name' => 'gestionar'], ['module' => 'roles', 'name' => 'gestionar'], ['module' => 'permisos', 'name' => 'gestionar'], ['module' => 'equipo', 'name' => 'gestionar'], ['module' => 'suscripcion', 'name' => 'gestionar']],
            ];
            return $permissions[(int)$params[0]] ?? [];
        }
        return [];
    }
}

function current_user() { return $GLOBALS['test_user']; }
require_once __DIR__ . '/../includes/functions.php';

function check_context(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
}

$GLOBALS['test_user'] = ['id' => 100, 'company_id' => 1, 'role_id' => 1, 'is_super_admin' => 0];
$_SESSION['active_assignment_id'] = 10;
check_context(contextual_role_name() === 'employee' && !can('tareas.crear') && managed_department_id() === 0, 'Staff context must have personal permissions');
check_context(can_edit_employee_job_profile(['id' => 10, 'company_id' => 1, 'employee_id' => 200, 'department_id' => 10]), 'Staff can edit own profile in active context');
check_context(!can_edit_employee_job_profile(['company_id' => 1, 'employee_id' => 201, 'department_id' => 10]), 'Staff must not edit another employee profile');

$_SESSION['active_assignment_id'] = 20;
check_context(contextual_role_name() === 'department_manager' && can('tareas.crear') && managed_department_id() === 20, 'Department manager context must grant team work only in that department');
check_context(!can('empleados.editar') && !company_wide_scope(), 'Department context must not grant account-wide administration');
check_context(!can_edit_employee_job_profile(['id' => 50, 'company_id' => 1, 'employee_id' => 201, 'department_id' => 20])
    && can_review_employee_job_profile(['id' => 50, 'company_id' => 1, 'employee_id' => 201, 'department_id' => 20])
    && !can_review_employee_job_profile(['id' => 51, 'company_id' => 1, 'employee_id' => 201, 'department_id' => 30])
    && can_edit_employee_job_profile(['id' => 10, 'company_id' => 1, 'employee_id' => 200, 'department_id' => 10])
    && !can_edit_employee_job_profile(['id' => 999, 'company_id' => 1, 'employee_id' => 200, 'department_id' => 20]), 'Manager reviews team profiles but edits only own canonical profile');

$_SESSION['active_assignment_id'] = 30;
check_context(contextual_role_name() === 'project_leader' && can('tareas.crear') && managed_department_id() === 30, 'Project leader context must work without changing account role');

$_SESSION['active_assignment_id'] = 999;
check_context(contextual_role_name() === 'employee' && !can('tareas.crear') && !isset($_SESSION['active_assignment_id']), 'Unknown context must fall back to primary');

$GLOBALS['test_user'] = ['id' => 101, 'company_id' => 1, 'role_id' => 4, 'is_super_admin' => 0];
check_context(!can('roles.gestionar') && !can('permisos.gestionar') && !can('equipo.gestionar') && !can('suscripcion.gestionar'), 'Company administrator must not manage provider settings');
$_SESSION['active_assignment_id'] = 10;
check_context(company_wide_scope() && can('usuarios.ver'), 'Director must retain company-wide permissions');
check_context(!can_edit_employee_job_profile(['id' => 50, 'company_id' => 1, 'employee_id' => 201, 'department_id' => 20])
    && can_review_employee_job_profile(['id' => 50, 'company_id' => 1, 'employee_id' => 201, 'department_id' => 20]), 'Company administrator reviews but cannot edit another profile');
check_context(can_edit_employee_job_profile(['id' => 10, 'company_id' => 1, 'employee_id' => 200, 'department_id' => null]), 'Director can edit own profile without a department in primary context');
$_SESSION['active_assignment_id'] = 20;
check_context(!company_wide_scope() && contextual_role_name() === 'department_manager' && managed_department_id() === 20 && !can('usuarios.ver') && can('tareas.crear'), 'Director in secondary manager context must have only department permissions');
check_context(!can_manage_department(10) && can_manage_department(20), 'Secondary manager must not manage other departments');
$_SESSION['active_assignment_id'] = 40;
check_context(!company_wide_scope() && contextual_role_name() === 'employee' && user_role_level() === 0 && !can('usuarios.ver') && !can('tareas.crear') && managed_department_id() === 0, 'Director in secondary member context must have employee permissions');
check_context(can_edit_employee_job_profile(['id' => 10, 'company_id' => 1, 'employee_id' => 200, 'department_id' => 10])
    && !can_edit_employee_job_profile(['id' => 40, 'company_id' => 1, 'employee_id' => 200, 'department_id' => 40]), 'Secondary member can edit only the canonical profile');
$_SESSION['active_assignment_id'] = 30;
check_context(!company_wide_scope() && contextual_role_name() === 'project_leader' && !can('usuarios.ver'), 'Director in secondary project context must not retain director permissions');
$_SESSION['active_assignment_id'] = 10;
check_context(company_wide_scope() && user_role_level() === 4 && can('usuarios.ver'), 'Returning to primary context must restore director permissions');

check_context(!can_edit_employee_job_profile(['company_id' => 1, 'employee_id' => 200]), 'Missing assignment ID must be denied');
check_context(!can_review_employee_job_profile(['id' => 50, 'company_id' => 2, 'employee_id' => 201, 'department_id' => 20]), 'Foreign company review must be denied');
check_context(!can_edit_employee_job_profile(['id' => 10, 'company_id' => 2, 'employee_id' => 200, 'department_id' => 10]), 'Foreign company profile must be denied');

echo "PASS: contextual permission switches and scope\n";
