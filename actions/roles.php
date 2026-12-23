<?php
/**
 * Edita y elimina roles de empresa (POST desde roles.php).
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();
require_scope(company_wide_scope());
require_super_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('roles.php');
}

require_csrf();
$action = $_POST['action'] ?? '';

if ($action === 'update') {
    $id = (int)($_POST['id'] ?? 0);
    $label = trim($_POST['label'] ?? '');
    $level = (int)($_POST['level'] ?? 0);

    $role = Database::row("SELECT * FROM roles WHERE id = ? AND is_company = 1", [$id]);
    if (!$role) {
        set_flash('error', 'Rol no encontrado.');
        redirect('roles.php');
    }
    if ($label === '') {
        set_flash('error', 'La etiqueta del rol es obligatoria.');
        redirect('roles.php');
    }
    try {
        Database::execute("UPDATE roles SET label = ?, level = ? WHERE id = ?", [$label, $level, $id]);
        audit('role.update', '#' . $id . ' ' . $label);
        set_flash('success', 'Rol "' . $label . '" actualizado.');
    } catch (Exception $e) {
        set_flash('error', 'No se pudo actualizar el rol.');
    }
    redirect('roles.php');
}

if ($action === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    $role = Database::row("SELECT * FROM roles WHERE id = ? AND is_company = 1", [$id]);
    if (!$role) {
        set_flash('error', 'Rol no encontrado.');
        redirect('roles.php');
    }
    $count = (int)Database::value("SELECT COUNT(*) FROM users WHERE role_id = ?", [$id]);
    if ($count > 0) {
        set_flash('error', 'No se puede eliminar un rol con usuarios asignados (' . $count . ').');
        redirect('roles.php');
    }
    try {
        Database::execute("DELETE FROM role_permission WHERE role_id = ?", [$id]);
        Database::execute("DELETE FROM roles WHERE id = ?", [$id]);
        audit('role.delete', '#' . $id . ' ' . ($role['label'] ?? ''));
        set_flash('success', 'Rol eliminado.');
    } catch (Exception $e) {
        set_flash('error', 'No se pudo eliminar el rol.');
    }
    redirect('roles.php');
}

redirect('roles.php');
