<?php
/**
 * Guarda la matriz de permisos (POST desde permissions.php).
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();
require_scope(company_wide_scope());
require_super_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('permissions.php');
}

require_csrf();

// Roles de empresa editables (el Super Admin de plataforma es siempre total)
$roles = Database::query("SELECT id FROM roles WHERE is_company = 1");
$allowedRoleIds = array_map(fn($r) => (int)$r['id'], $roles);

$pdo = Database::getInstance()->getPdo();
$idsValid = Database::query("SELECT id FROM permissions WHERE NOT (module IN ('roles','permisos','equipo','suscripcion') AND name = 'gestionar')");
$validIds = array_map(fn($r) => (int)$r['id'], $idsValid);

try {
    $pdo->beginTransaction();
    $stmtDel = $pdo->prepare("DELETE FROM role_permission WHERE role_id = ?");
    $stmtIns = $pdo->prepare(
        "INSERT IGNORE INTO role_permission (role_id, permission_id) VALUES (?, ?)"
    );

    $granted = 0;
    foreach ($allowedRoleIds as $roleId) {
        $checked = array_filter(array_map('intval', $_POST['perm'][$roleId] ?? []));
        $checked = array_values(array_intersect($checked, $validIds));
        $stmtDel->execute([$roleId]);
        foreach ($checked as $permId) {
            $stmtIns->execute([$roleId, $permId]);
            $granted++;
        }
    }
    $pdo->commit();
    audit('permissions.update', $granted . ' accesos marcados');
    set_flash('success', 'Matriz de permisos actualizada (' . $granted . ' accesos marcados).');
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_flash('error', 'No se pudo guardar la matriz.');
}

redirect('permissions.php');
