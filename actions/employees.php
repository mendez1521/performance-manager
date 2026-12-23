<?php
/**
 * Crea un empleado (POST desde employees.php).
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();
require_scope(company_wide_scope());
require_permission(['create'=>'empleados.crear','update'=>'empleados.editar','delete'=>'empleados.eliminar'][$_POST['action'] ?? 'create'] ?? 'empleados.crear', 'employees.php');

$user = $GLOBALS['current_user'];
$companyId = current_company_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = $_POST['action'] ?? 'create';
    $name  = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $dept  = (int)($_POST['department_id'] ?? 0);
    $sup   = (int)($_POST['supervisor_id'] ?? 0);
    $password = (string)($_POST['password'] ?? '');
    $passwordConfirm = (string)($_POST['password_confirm'] ?? '');

    $postPos = $_POST['position_id'] ?? '0';
    $posName = ($postPos === '__new__') ? trim($_POST['position_name'] ?? '') : '';
    $posSelected = ($postPos !== '__new__') ? (int)$postPos : 0;

    // Resuelve el id del puesto: usa el seleccionado o crea uno nuevo con el nombre.
    $resolve_position = function($dept) use ($companyId, $posSelected, $posName) {
        if ($posSelected > 0) {
            return $posSelected;
        }
        if ($posName === '') {
            return null;
        }
        $existing = Database::row("SELECT id FROM positions WHERE company_id = ? AND name = ?", [$companyId, $posName]);
        if ($existing) {
            return (int)$existing['id'];
        }
        return (int)Database::execute(
            "INSERT INTO positions (company_id, department_id, name, level) VALUES (?,?,?,0)",
            [$companyId, $dept ?: null, $posName]
        );
    };

    if ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        $emp = Database::row("SELECT * FROM employees WHERE id = ? AND company_id = ?", [$id, $companyId]);
        if (!$emp) {
            set_flash('error', 'Empleado no encontrado.');
            redirect('employees.php');
        }
        if ($name === '' || $email === '') {
            set_flash('error', 'Nombre y correo son obligatorios.');
            redirect('employees.php');
        }
        // Cambio de contraseña opcional: solo si el admin escribió una nueva.
        if ($password !== '' || $passwordConfirm !== '') {
            require_scope(can_reset_employee_password($id));
            if (strlen($password) < 8) {
                set_flash('error', 'La contraseña debe tener al menos 8 caracteres.');
                redirect('employees.php');
            }
            if ($password !== $passwordConfirm) {
                set_flash('error', 'Las contraseñas no coinciden.');
                redirect('employees.php');
            }
        }
        // Validar que el correo no lo use otro usuario
        $other = Database::row("SELECT id FROM users WHERE email = ? AND id != ?", [$email, (int)$emp['user_id']]);
        if ($other) {
            set_flash('error', 'Ese correo ya está en uso por otro usuario.');
            redirect('employees.php');
        }
        try {
            Database::begin();
            // Actualizar usuario vinculado (nombre/correo y, si aplica, contraseña)
            if ($emp['user_id']) {
                if ($password !== '') {
                    Database::execute(
                        "UPDATE users SET name = ?, email = ?, password = ?, must_change_password=1 WHERE id = ? AND company_id = ? AND is_super_admin=0",
                        [$name, $email, password_hash($password, PASSWORD_DEFAULT), (int)$emp['user_id'], $companyId]
                    );
                } else {
                    Database::execute("UPDATE users SET name = ?, email = ? WHERE id = ?", [$name, $email, (int)$emp['user_id']]);
                }
            }
            // Resolver posición (seleccionada/nueva)
            $pid = $resolve_position($dept);
            $positionChanged = (int)$emp['position_id'] !== (int)$pid;
            if ($positionChanged || (int)$emp['department_id'] !== $dept || (int)$emp['supervisor_id'] !== $sup) {
                validate_assignment_relations($companyId, $id, $dept, $pid, $sup);
                Database::execute(
                    "UPDATE employees SET department_id = ?, position_id = ?, supervisor_id = ? WHERE id = ? AND company_id = ?",
                    [$dept ?: null, $pid, $sup ?: null, $id, $companyId]
                );
                sync_primary_employee_assignment($id, $companyId);
                if ($pid && $positionChanged) apply_primary_position_role($id, $companyId);
            }
            audit('employee.update', '#' . $id . ' ' . $name);
            Database::commit();
            set_flash('success', 'Empleado "' . $name . '" actualizado.');
        } catch (Throwable $e) {
            Database::rollback();
            set_flash('error', 'No se pudo actualizar el empleado.');
        }
        redirect('employees.php');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $emp = Database::row("SELECT id, user_id FROM employees WHERE id = ? AND company_id = ?", [$id, $companyId]);
        if (!$emp) {
            set_flash('error', 'Empleado no encontrado.');
            redirect('employees.php');
        }
        try {
            // Si el usuario pertenece solo a este empleado y no es el actual, se desactiva
            Database::begin();
            clear_employee_assignment_references($id, $companyId);
            Database::execute("DELETE FROM employees WHERE id = ? AND company_id = ?", [$id, $companyId]);
            if ($emp['user_id'] && (int)$emp['user_id'] !== (int)$user['id']) {
                Database::execute("UPDATE users SET is_active = 0 WHERE id = ?", [(int)$emp['user_id']]);
            }
            audit('employee.delete', '#' . $id);
            Database::commit();
            set_flash('success', 'Empleado eliminado.');
        } catch (Throwable $e) {
            Database::rollback();
            set_flash('error', 'No se pudo eliminar el empleado.');
        }
        redirect('employees.php');
    }

    if ($name === '' || $email === '') {
        set_flash('error', 'Completa los campos obligatorios del empleado.');
        redirect('employees.php');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        set_flash('error', 'Escribe un correo válido para el empleado.');
        redirect('employees.php');
    }
    if (Database::row('SELECT id FROM users WHERE email = ?', [$email])) {
        set_flash('error', 'Ese correo ya está en uso.');
        redirect('employees.php');
    }
    if (strlen($password) < 8) {
        set_flash('error', 'Define una contraseña de al menos 8 caracteres para el empleado.');
        redirect('employees.php');
    }
    if ($password !== $passwordConfirm) {
        set_flash('error', 'Las contraseñas no coinciden.');
        redirect('employees.php');
    }

    try {
        Database::begin();
        validate_assignment_relations($companyId, 0, $dept, $posSelected, $sup);
        // Crear usuario vinculado
        $role = Database::row("SELECT id FROM roles WHERE name='employee'");
        $roleId = $role ? (int)$role['id'] : null;
        $uid = Database::execute(
            "INSERT INTO users (company_id, role_id, name, email, password, is_active, email_verified_at)
             VALUES (?,?,?,?,?,1,NOW())",
            [$companyId, $roleId, $name, $email, password_hash($password, PASSWORD_DEFAULT)]
        );

        // Puesto: seleccionado o creado si se escribió uno nuevo
        $pid = $resolve_position($dept);

        $employeeId = Database::execute(
            "INSERT INTO employees (company_id, user_id, department_id, position_id, supervisor_id, hired_at, status)
             VALUES (?,?,?,?,?, CURDATE(), 'active')",
            [$companyId, $uid, $dept ?: null, $pid, $sup ?: null]
        );
        sync_primary_employee_assignment((int)$employeeId, $companyId);
        if ($pid) apply_primary_position_role((int)$employeeId, $companyId);
        audit('employee.create', 'usuarios #' . $uid . ' ' . $name);
        Database::commit();

        set_flash('success', 'Empleado ' . $name . ' creado correctamente.');
    } catch (Throwable $e) {
        Database::rollback();
        set_flash('error', 'No se pudo crear el empleado.');
    }
    redirect('employees.php');
}

redirect('employees.php');
