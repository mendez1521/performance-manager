<?php
require_once __DIR__.'/../includes/boot.php';
require_once __DIR__.'/../includes/company_permissions.php';
require_login();
if (!can_manage_company_permissions()) { http_response_code(403); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
require_csrf();
$roleId = (int)($_POST['role_id'] ?? 0);
$role = company_permission_role($roleId);
if (!$role || !Database::tableExists('company_permission_restrictions')) { set_flash('error', 'No se pudo guardar la configuración.'); redirect('company-permissions.php'); }
$companyId = (int)current_user()['company_id'];
$action = (string)($_POST['action'] ?? '');
if (!in_array($action, ['save','reset'], true)) { http_response_code(400); exit; }
$permissions = company_role_permissions($roleId);
$validIds = array_map(static fn($p) => (int)$p['id'], $permissions);
$posted = is_array($_POST['allowed'] ?? null) ? $_POST['allowed'] : [];
$allowed = array_map('intval', $posted);
if (array_diff($allowed, $validIds)) { http_response_code(400); exit; }
$denied = $action === 'reset' ? [] : array_values(array_diff($validIds, $allowed));
try {
    Database::begin();
    Database::execute('DELETE FROM company_permission_restrictions WHERE company_id = ? AND role_id = ?', [$companyId, $roleId]);
    foreach ($denied as $permissionId) Database::execute('INSERT INTO company_permission_restrictions (company_id, role_id, permission_id) VALUES (?,?,?)', [$companyId, $roleId, $permissionId]);
    Database::commit();
    audit('company_permissions.update', 'role #'.$roleId.' restrictions '.count($denied));
    set_flash('success', $action === 'reset' ? 'Se restauraron los permisos generales para este rol.' : 'Se actualizaron los accesos de este rol en tu empresa.');
} catch (Throwable $e) {
    Database::rollback();
    error_log('Company permission update failed: '.$e->getMessage());
    set_flash('error', 'No se pudo guardar la configuración.');
}
redirect('company-permissions.php?role='.$roleId);
