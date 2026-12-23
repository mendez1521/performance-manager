<?php
/**
 * Descarga segura del archivo de una entrega.
 * Solo el empleado que entregó, el revisor o la administración pueden acceder.
 */
require_once __DIR__ . '/includes/boot.php';
require_once __DIR__ . '/includes/private_files.php';
require_login();
header('Cache-Control: private, no-store');

$user = current_user();
$companyId = current_company_id();
$id = (int)($_GET['id'] ?? 0);

$del = Database::row(
    "SELECT del.*, emp.user_id AS emp_user, remp.user_id AS reviewer_user
     FROM deliverables del
     JOIN employees emp ON emp.id = del.employee_id
     LEFT JOIN employees remp ON remp.id = del.reviewer_id
     WHERE del.id = ? AND del.company_id = ?",
    [$id, $companyId]
);

if (!$del || empty($del['file_path'])) {
    http_response_code(404);
    exit(pm_system_label('Archivo no encontrado.'));
}

$role = Database::value("SELECT name FROM roles WHERE id = ?", [$user['role_id'] ?? 0]);
$isAdmin = can('entregables.revisar');
$isAdmin = $isAdmin && (bool)scoped_resource('deliverables', $id, true);
$canView = can('entregables.descargar') && (
    $isAdmin
    || (int)$del['emp_user'] === (int)$user['id']
    || ((int)$del['reviewer_user'] > 0 && (int)$del['reviewer_user'] === (int)$user['id'] && (bool)scoped_resource('deliverables', $id, true))
);

if (!$canView) {
    http_response_code(403);
    exit(pm_system_label('No tienes permiso para ver este archivo.'));
}

pm_send_private_file('deliverables', $del['file_path'], (string)$del['file_name']);
