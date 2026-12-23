<?php
/**
 * Crea un departamento (POST desde departments.php).
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();
require_permission('departamentos.gestionar', 'departments.php');

$user = $GLOBALS['current_user'];
$companyId = current_company_id();

function sync_department_members($departmentId, $companyId, $selectedIds, $managerId) {
    if (!is_array($selectedIds)) throw new DomainException('La lista de integrantes no es válida.');
    $ids = array_values(array_unique(array_filter(array_map('intval', $selectedIds), fn($id) => $id > 0)));
    if (count($ids) > 500) throw new DomainException('Selecciona hasta 500 integrantes.');
    if ($managerId > 0 && !in_array($managerId, $ids, true)) $ids[] = $managerId;
    if ($ids) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $found = (int)Database::value("SELECT COUNT(*) FROM employees e JOIN users u ON u.id=e.user_id AND u.company_id=e.company_id WHERE e.company_id=? AND e.id IN ($placeholders) AND e.status='active' AND u.is_active=1", array_merge([$companyId], $ids));
        if ($found !== count($ids)) throw new DomainException('Selecciona únicamente empleados activos de esta empresa.');
    }
    $wanted = array_fill_keys($ids, true);
    $assignments = Database::query('SELECT id, employee_id, is_primary, status FROM employee_assignments WHERE company_id=? AND department_id=? ORDER BY is_primary DESC, id', [$companyId, $departmentId]);
    $byEmployee = [];
    foreach ($assignments as $assignment) $byEmployee[(int)$assignment['employee_id']][] = $assignment;
    foreach ($byEmployee as $employeeId => $existing) {
        if (isset($wanted[$employeeId])) continue;
        foreach ($existing as $assignment) {
            if ((int)$assignment['is_primary'] === 1 || $assignment['status'] !== 'active' || $employeeId === $managerId) continue;
            Database::execute("UPDATE employee_assignments SET status='inactive' WHERE id=? AND company_id=?", [(int)$assignment['id'], $companyId]);
            audit('assignment.deactivate', '#' . $assignment['id'] . ' department #' . $departmentId);
        }
    }
    foreach ($ids as $employeeId) {
        $existing = $byEmployee[$employeeId] ?? [];
        if (array_filter($existing, fn($a) => $a['status'] === 'active')) continue;
        if ($existing) {
            $assignment = $existing[0];
            Database::execute("UPDATE employee_assignments SET status='active', start_date=NULL, end_date=NULL, context_role=? WHERE id=? AND company_id=?", [$employeeId === $managerId ? 'department_manager' : 'member', (int)$assignment['id'], $companyId]);
            audit('assignment.reactivate', '#' . $assignment['id'] . ' department #' . $departmentId);
        } else {
            $newId = (int)Database::execute("INSERT INTO employee_assignments (company_id,employee_id,department_id,context_role,allocation_percent,status) VALUES (?,?,?, ?,0,'active')", [$companyId,$employeeId,$departmentId,$employeeId === $managerId ? 'department_manager' : 'member']);
            audit('assignment.create', '#' . $newId . ' employee #' . $employeeId . ' department #' . $departmentId);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
if (!company_wide_scope()) {
    require_scope(($_POST['action'] ?? '') === 'update' && can_manage_department((int)($_POST['id'] ?? 0)));
    $official = Database::value('SELECT manager_id FROM departments WHERE id=? AND company_id=?',[(int)$_POST['id'],current_company_id()]);
    require_scope((int)($_POST['manager_id'] ?? 0) === (int)$official);
}
    $action      = $_POST['action'] ?? 'create';
    $name        = trim($_POST['name'] ?? '');
    $managerId   = (int)($_POST['manager_id'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $manageMembers = company_wide_scope() && ($_POST['manage_members'] ?? '') === '1';
    $selectedMemberIds = $_POST['member_ids'] ?? [];

    try {
        Database::begin();
        validate_assignment_relations($companyId, 0, null, null, $managerId);
        if ($action === 'update') {
            $id = (int)($_POST['id'] ?? 0);

            // Verificar que el depto pertenece a la empresa
            $dept = Database::row("SELECT id, manager_id, parent_id FROM departments WHERE id = ? AND company_id = ? FOR UPDATE", [$id, $companyId]);
            if (!$dept) {
                set_flash('error', 'Departamento no encontrado.');
                redirect('departments.php');
            }
            if ($name === '') {
                set_flash('error', 'El nombre del departamento es obligatorio.');
                redirect('departments.php');
            }
            Database::execute(
                'UPDATE departments SET name = ?, manager_id = ?, description = ?, parent_id = ? WHERE id = ? AND company_id = ?',
                [$name, $managerId ?: null, $description ?: null, $dept['parent_id'], $id, $companyId]
            );
            sync_department_assignment_manager($id, $companyId, $dept['manager_id']);
            if ($manageMembers) sync_department_members($id, $companyId, $selectedMemberIds, $managerId);
            audit('department.update', '#' . $id . ' ' . $name);
            set_flash('success', 'Departamento "' . $name . '" actualizado.');
        } elseif ($action === 'delete') {
            require_scope(company_wide_scope());
            $id = (int)($_POST['id'] ?? 0);
            $dept = Database::row("SELECT id FROM departments WHERE id = ? AND company_id = ?", [$id, $companyId]);
            if (!$dept) {
                set_flash('error', 'Departamento no encontrado.');
                redirect('departments.php');
            }
            $activeMembers=(int)Database::value("SELECT COUNT(*) FROM employee_assignments WHERE company_id=? AND department_id=? AND status='active' AND (start_date IS NULL OR start_date<=CURDATE()) AND (end_date IS NULL OR end_date>=CURDATE())",[$companyId,$id]);
            if($activeMembers) throw new DomainException('Reasigna primero a los integrantes activos de este departamento.');
            Database::execute('UPDATE departments SET is_active = 0 WHERE id = ? AND company_id = ?', [$id, $companyId]);
            audit('department.deactivate', '#' . $id);
            set_flash('success', 'Departamento eliminado del listado activo. Su historial se conserva y puede restaurarse.');
        } elseif ($action === 'activate') {
            require_scope(company_wide_scope());
            $id = (int)($_POST['id'] ?? 0);
            $dept = Database::row('SELECT id FROM departments WHERE id = ? AND company_id = ?', [$id, $companyId]);
            if (!$dept) throw new DomainException('Departamento no encontrado.');
            Database::execute('UPDATE departments SET is_active = 1 WHERE id = ? AND company_id = ?', [$id, $companyId]);
            audit('department.activate', '#' . $id);
            set_flash('success', 'Departamento reactivado.');
        } else {
            if ($name === '') {
                set_flash('error', 'El nombre del departamento es obligatorio.');
                redirect('departments.php');
            }
            Database::execute(
                'INSERT INTO departments (company_id, name, manager_id, parent_id, description) VALUES (?,?,?,?,?)',
                [$companyId, $name, $managerId ?: null, null, $description ?: null]
            );
            $newDepartmentId = (int)Database::getInstance()->getPdo()->lastInsertId();
            sync_department_assignment_manager($newDepartmentId,$companyId);
            if ($manageMembers) sync_department_members($newDepartmentId, $companyId, $selectedMemberIds, $managerId);
            audit('department.create', '#' . $newDepartmentId . ' ' . $name);
            set_flash('success', 'Departamento "' . $name . '" creado.');
        }
        Database::commit();
    } catch (DomainException $e) {
        Database::rollback();
        set_flash('error', $e->getMessage());
    } catch (Exception $e) {
        Database::rollback();
        set_flash('error', 'No se pudo completar la operación.');
    }
    redirect('departments.php');
}

redirect('departments.php');
