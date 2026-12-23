<?php
require_once __DIR__ . '/../includes/boot.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('employees.php');
require_csrf();

$employeeId = (int)($_POST['employee_id'] ?? 0);
if (!can_reset_employee_password($employeeId)) {
    set_flash('error', 'No tienes permiso para restablecer la contraseña de esta persona.');
    redirect('employees.php');
}
$password = (string)($_POST['password'] ?? '');
$confirmation = (string)($_POST['password_confirm'] ?? '');
if (strlen($password) < 8 || strlen($password) > 128 || $password !== $confirmation) {
    set_flash('error', 'La nueva contraseña debe tener entre 8 y 128 caracteres y coincidir en ambos campos.');
    redirect('employees.php');
}
$target = Database::row('SELECT e.user_id,u.name,u.email FROM employees e JOIN users u ON u.id=e.user_id AND u.company_id=e.company_id WHERE e.id=? AND e.company_id=?', [$employeeId,current_company_id()]);
if (!$target) redirect('employees.php');
Database::execute('UPDATE users SET password=?, must_change_password=1 WHERE id=? AND company_id=? AND is_super_admin=0', [password_hash($password, PASSWORD_DEFAULT),(int)$target['user_id'],current_company_id()]);
Database::execute('DELETE FROM password_resets WHERE email=?', [$target['email']]);
audit('password.supervisor_reset', 'empleado #' . $employeeId);
set_flash('success', 'Contraseña de ' . $target['name'] . ' restablecida. Comunícale la nueva de forma privada.');
redirect('employees.php');
