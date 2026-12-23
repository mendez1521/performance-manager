<?php
/**
 * Crea un puesto (POST desde positions.php).
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();
require_permission('puestos.gestionar', 'positions.php');

$user = $GLOBALS['current_user'];
$companyId = current_company_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
if (!company_wide_scope()) {
    $oldPosition = !empty($_POST['id']) ? Database::row('SELECT department_id FROM positions WHERE id=? AND company_id=?',[(int)$_POST['id'],current_company_id()]) : null;
    require_scope((empty($_POST['id']) || ($oldPosition && can_manage_department($oldPosition['department_id']))) && (($_POST['action'] ?? '') === 'delete' || can_manage_department((int)($_POST['department_id'] ?? 0))));
}
    $action          = $_POST['action'] ?? 'create';
    $name            = trim($_POST['name'] ?? '');
    $departmentId    = (int)($_POST['department_id'] ?? 0);
    $level           = (int)($_POST['level'] ?? 0);
    $responsibilities = trim($_POST['responsibilities'] ?? '');

    if ($action !== 'delete') {
        $levelInput = (string)($_POST['level'] ?? '');
        if ($name === '' || mb_strlen($name) > 80 || !preg_match('/^[0-5]$/', $levelInput)) {
            set_flash('error', 'Indica un nombre de hasta 80 caracteres y un nivel válido entre 0 y 5.');
            redirect('positions.php');
        }
    }

    try {
        Database::begin();
        validate_assignment_relations($companyId, 0, $departmentId, null, null);
        if ($action === 'update') {
            $id = (int)($_POST['id'] ?? 0);
            $pos = Database::row("SELECT id FROM positions WHERE id = ? AND company_id = ?", [$id, $companyId]);
            if (!$pos) {
                set_flash('error', 'Puesto no encontrado.');
                redirect('positions.php');
            }
            if ($name === '') {
                set_flash('error', 'El nombre del puesto es obligatorio.');
                redirect('positions.php');
            }
            Database::execute(
                "UPDATE positions SET name = ?, department_id = ?, level = ?, responsibilities = ? WHERE id = ? AND company_id = ?",
                [$name, $departmentId ?: null, $level, $responsibilities ?: null, $id, $companyId]
            );
            foreach (Database::query('SELECT id FROM employees WHERE position_id=? AND company_id=?', [$id,$companyId]) as $assignedEmployee) {
                apply_primary_position_role((int)$assignedEmployee['id'],$companyId);
            }
            audit('position.update', '#' . $id . ' ' . $name);
            set_flash('success', 'Puesto "' . $name . '" actualizado.');
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $pos = Database::row("SELECT id FROM positions WHERE id = ? AND company_id = ?", [$id, $companyId]);
            if (!$pos) {
                set_flash('error', 'Puesto no encontrado.');
                redirect('positions.php');
            }
            Database::execute("UPDATE employees SET position_id = NULL WHERE position_id = ? AND company_id = ?", [$id, $companyId]);
            Database::execute("DELETE FROM positions WHERE id = ? AND company_id = ?", [$id, $companyId]);
            audit('position.delete', '#' . $id);
            set_flash('success', 'Puesto eliminado.');
        } else {
            if ($name === '') {
                set_flash('error', 'El nombre del puesto es obligatorio.');
                redirect('positions.php');
            }
            Database::execute(
                "INSERT INTO positions (company_id, department_id, name, level, responsibilities)
                 VALUES (?,?,?,?,?)",
                [$companyId, $departmentId ?: null, $name, $level, $responsibilities ?: null]
            );
            audit('position.create', '#' . Database::getInstance()->getPdo()->lastInsertId() . ' ' . $name);
            set_flash('success', 'Puesto "' . $name . '" creado.');
        }
        Database::commit();
    } catch (Throwable $e) {
        Database::rollback();
        set_flash('error', 'No se pudo completar la operación.');
    }
    redirect('positions.php');
}

redirect('positions.php');
