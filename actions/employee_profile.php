<?php
/**
 * Perfil del empleado - actualizar su número de contacto.
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php');
}
require_csrf();

$action  = $_POST['action'] ?? '';
$companyId = current_company_id();
$myEmpId = my_employee_id();

if ($myEmpId <= 0) {
    set_flash('error', 'Tu cuenta no está vinculada a un empleado de esta empresa.');
    redirect('dashboard.php');
}

if ($action !== 'update_contact') {
    redirect('dashboard.php');
}

$phone = trim($_POST['phone'] ?? '');

// Normalización ligera: quitar espacios y no permitir textos extraños.
$phone = (string)preg_replace('/\s+/', '', $phone);
if ($phone !== '' && !preg_match('/^\+?[0-9]{7,15}$/', $phone)) {
    set_flash('error', 'El número de celular no es válido. Ej. +34600000000');
    redirect('employee_profile.php?id=' . $myEmpId);
}

try {
    Database::execute(
        'UPDATE employees SET phone = ? WHERE id = ? AND company_id = ? AND user_id = ?',
        [$phone ?: null, $myEmpId, $companyId, (int)current_user()['id']]
    );
    audit('employee_profile.update_contact', 'empleado #' . $myEmpId);
    set_flash('success', 'Número de contacto guardado.');
} catch (Exception $e) {
    set_flash('error', 'No se pudo guardar.');
}

redirect('employee_profile.php?id=' . $myEmpId);
