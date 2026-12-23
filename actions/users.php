<?php
/**
 * Crea un usuario de empresa (POST desde users.php).
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();
require_scope(company_wide_scope());
require_permission('usuarios.gestionar', 'users.php');

$user = $GLOBALS['current_user'];
$companyId = current_company_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action   = $_POST['action'] ?? 'create';
    $name     = trim($_POST['name'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $roleId   = (int)($_POST['role_id'] ?? 0);
    $deptId   = (int)($_POST['department_id'] ?? 0);
    $positionId = (int)($_POST['position_id'] ?? 0);
    $active   = isset($_POST['is_active']) ? 1 : 0;

    if (in_array($action, ['create','update'], true) && $positionId > 0) {
        $position = Database::row('SELECT id,department_id,level FROM positions WHERE id=? AND company_id=?', [$positionId,$companyId]);
        if (!$position || ($position['department_id'] && $deptId && (int)$position['department_id'] !== $deptId)) {
            set_flash('error', 'La posición debe pertenecer al departamento principal seleccionado.');
            redirect('users.php');
        }
        if (!$deptId) $deptId = (int)$position['department_id'];
        $level = max(0,min(5,(int)$position['level']));
        $roleName = ['employee','manager','project_leader','department_manager','director','executive'][$level];
        $roleId = (int)Database::value('SELECT id FROM roles WHERE name=? AND is_company=1', [$roleName]);
        if (!$roleId) { set_flash('error','No existe un rol para el nivel de esa posición.'); redirect('users.php'); }
    }

    if (in_array($action, ['create', 'update'], true) && $roleId > 0 &&
        !Database::row('SELECT id FROM roles WHERE id = ? AND is_company = 1 AND level BETWEEN 0 AND 5', [$roleId])) {
        set_flash('error', 'Selecciona un rol válido de empresa.');
        redirect('users.php');
    }

    if ($action === 'reset_password') {
        $uid = (int)($_POST['id'] ?? 0);
        $confirm = (string)($_POST['confirm_password'] ?? '');
        $target = Database::row('SELECT id,name FROM users WHERE id=? AND company_id=? AND is_super_admin=0', [$uid,$companyId]);
        if (!$target) {
            set_flash('error', 'Usuario no encontrado en esta empresa.');
        } elseif (strlen($password) < 8 || strlen($password) > 128 || $password !== $confirm) {
            set_flash('error', 'La nueva contraseña debe tener entre 8 y 128 caracteres y coincidir en ambos campos.');
        } else {
            Database::execute('UPDATE users SET password=?, must_change_password=1 WHERE id=? AND company_id=?',
                [password_hash($password, PASSWORD_DEFAULT),$uid,$companyId]);
            Database::execute('DELETE FROM password_resets WHERE email=(SELECT email FROM users WHERE id=? AND company_id=?)', [$uid,$companyId]);
            audit('password.admin_reset', 'usuario #' . $uid);
            set_flash('success', 'Contraseña de ' . $target['name'] . ' restablecida. Comunícale la nueva de forma privada.');
        }
        redirect('users.php');
    }

    if ($action === 'update') {
        $uid = (int)($_POST['id'] ?? 0);
        $targetUser = Database::row("SELECT * FROM users WHERE id = ? AND company_id = ? AND is_super_admin = 0", [$uid, $companyId]);
        if (!$targetUser) {
            set_flash('error', 'Usuario no encontrado.');
            redirect('users.php');
        }
        if ($name === '' || $email === '') {
            set_flash('error', 'Nombre y correo son obligatorios.');
            redirect('users.php');
        }
        $other = Database::row("SELECT id FROM users WHERE email = ? AND id != ?", [$email, $uid]);
        if ($other) {
            set_flash('error', 'Ese correo ya está en uso por otro usuario.');
            redirect('users.php');
        }
        if ($password !== '' && (strlen($password) < 8 || strlen($password) > 128)) {
            set_flash('error', 'La contraseña nueva debe tener entre 8 y 128 caracteres.');
            redirect('users.php');
        }
        try {
            Database::begin();
            validate_assignment_relations($companyId, 0, $deptId, $positionId, null);
            $roleChanged = (int)($targetUser['role_id'] ?? 0) !== $roleId;
            $newRoleName = $roleChanged ? (string)Database::value('SELECT name FROM roles WHERE id=? AND is_company=1', [$roleId]) : '';
            $sql = "UPDATE users SET name = ?, email = ?, role_id = ?, is_active = ? WHERE id = ? AND company_id = ?";
            $params = [$name, $email, $roleId ?: null, $active, $uid, $companyId];
            // Actualizar contraseña solo si se envió una nueva
            if ($password !== '') {
                $sql = "UPDATE users SET name = ?, email = ?, role_id = ?, is_active = ?, password = ?, must_change_password=1 WHERE id = ? AND company_id = ?";
                $params = [$name, $email, $roleId ?: null, $active, password_hash($password, PASSWORD_DEFAULT), $uid, $companyId];
            }
            Database::execute($sql, $params);
            // Actualizar departamento del empleado vinculado

            foreach (Database::query('SELECT id,department_id,position_id FROM employees WHERE user_id = ? AND company_id = ? FOR UPDATE', [$uid, $companyId]) as $employee) {
                $positionChanged = (int)$employee['position_id'] !== $positionId;
                if (!$positionChanged && !$roleChanged && (int)$employee['department_id'] === $deptId) continue;
                Database::execute('UPDATE employees SET department_id=?, position_id=? WHERE id=? AND company_id=?', [$deptId ?: null,$positionId ?: null,$employee['id'],$companyId]);
                if ($roleChanged && assignments_available()) {
                    // An account role change controls the principal context. Other
                    // departments retain their own independently assigned roles.
                    $primary = Database::row('SELECT id,department_id FROM employee_assignments WHERE employee_id=? AND company_id=? AND is_primary=1 FOR UPDATE', [(int)$employee['id'], $companyId]);
                    if ($primary) {
                        if ($newRoleName !== 'department_manager' && $primary['department_id']) {
                            Database::execute('UPDATE departments SET manager_id=NULL WHERE id=? AND company_id=? AND manager_id=?', [(int)$primary['department_id'], $companyId, (int)$employee['id']]);
                        }
                        $contextRole = in_array($newRoleName, ['department_manager', 'project_leader'], true) ? $newRoleName : 'member';
                        Database::execute('UPDATE employee_assignments SET context_role=? WHERE id=? AND company_id=?', [$contextRole, (int)$primary['id'], $companyId]);
                        audit('assignment.role_change', '#' . (int)$primary['id'] . ' -> ' . $contextRole . ' (account role)');
                    }
                }
                sync_primary_employee_assignment((int)$employee['id'], $companyId);
                if ($positionId) apply_primary_position_role((int)$employee['id'], $companyId);
            }
            audit('user.update', '#' . $uid . ' ' . $name . ' (' . $email . ')');
            Database::commit();
            set_flash('success', 'Usuario "' . $name . '" actualizado.');
        } catch (Throwable $e) {
            Database::rollback();
            set_flash('error', 'No se pudo actualizar el usuario.');
        }
        redirect('users.php');
    }

    if ($action === 'delete') {
        $uid = (int)($_POST['id'] ?? 0);
        // No permitir eliminarse a sí mismo
        if ($uid === (int)$user['id']) {
            set_flash('error', 'No puedes eliminar tu propia cuenta.');
            redirect('users.php');
        }
        $targetUser = Database::row("SELECT * FROM users WHERE id = ? AND company_id = ? AND is_super_admin = 0", [$uid, $companyId]);
        if (!$targetUser) {
            set_flash('error', 'Usuario no encontrado.');
            redirect('users.php');
        }
        try {
            Database::begin();
            foreach (Database::query('SELECT id FROM employees WHERE user_id = ? AND company_id = ?', [$uid, $companyId]) as $employee) {
                clear_employee_assignment_references((int)$employee['id'], $companyId);
            }
            Database::execute("DELETE FROM employees WHERE user_id = ? AND company_id = ?", [$uid, $companyId]);
            Database::execute("DELETE FROM users WHERE id = ? AND company_id = ?", [$uid, $companyId]);
            audit('user.delete', '#' . $uid . ' ' . ($targetUser['email'] ?? ''));
            Database::commit();
            set_flash('success', 'Usuario eliminado.');
        } catch (Throwable $e) {
            Database::rollback();
            set_flash('error', 'No se pudo eliminar el usuario.');
        }
        redirect('users.php');
    }

    if ($name === '' || $email === '' || $password === '') {
        set_flash('error', 'Nombre, correo y contraseña son obligatorios.');
        redirect('users.php');
    }
    if (strlen($password) < 8 || strlen($password) > 128) {
        set_flash('error', 'La contraseña debe tener entre 8 y 128 caracteres.');
        redirect('users.php');
    }
    if (Database::row('SELECT id FROM users WHERE email = ?', [$email])) {
        set_flash('error', 'Ese correo ya está en uso.');
        redirect('users.php');
    }

    try {
        Database::begin();
        validate_assignment_relations($companyId, 0, $deptId, $positionId, null);
        Database::execute(
            "INSERT INTO users (company_id, role_id, name, email, password, is_active, email_verified_at)
             VALUES (?,?,?,?,?,?, NOW())",
            [$companyId, $roleId ?: null, $name, $email, password_hash($password, PASSWORD_DEFAULT), $active]
        );
        $uid = Database::getInstance()->getPdo()->lastInsertId();
        $employeeId = Database::execute(
            "INSERT INTO employees (company_id, user_id, department_id, position_id, status) VALUES (?,?,?,?,'active')",
            [$companyId, $uid, $deptId ?: null, $positionId ?: null]
        );
        sync_primary_employee_assignment((int)$employeeId, $companyId);
        if ($positionId) apply_primary_position_role((int)$employeeId, $companyId);
        audit('user.create', '#' . $uid . ' ' . $name . ' (' . $email . ')');
        Database::commit();
        set_flash('success', 'Usuario "' . $name . '" creado.');
    } catch (Throwable $e) {
        Database::rollback();
        set_flash('error', 'No se pudo crear el usuario.');
    }
    redirect('users.php');
}

redirect('users.php');
