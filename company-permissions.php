<?php
require_once __DIR__.'/includes/boot.php';
require_once __DIR__.'/includes/company_permissions.php';
require_login();
if (!can_manage_company_permissions()) redirect('dashboard.php');
$ready = Database::tableExists('company_permission_restrictions');
$roles = company_permission_roles();
$roleId = (int)($_GET['role'] ?? ($roles[0]['id'] ?? 0));
$role = company_permission_role($roleId) ?? ($roles[0] ?? null);
$roleId = (int)($role['id'] ?? 0);
$permissions = $role ? company_role_permissions($roleId) : [];
$restrictions = $ready && $role ? array_column(Database::query('SELECT permission_id FROM company_permission_restrictions WHERE company_id = ? AND role_id = ?', [(int)current_user()['company_id'], $roleId]), 'permission_id') : [];
$restrictions = array_map('intval', $restrictions);
$groups = [];
foreach ($permissions as $permission) $groups[$permission['module']][] = $permission;
$active_page = 'company_permissions'; $page_title = 'Permisos de mi empresa';
require __DIR__.'/partials/head.php'; require __DIR__.'/partials/sidebar.php';
?>
<div class="page-header"><div><h1>Permisos de mi empresa</h1><p class="page-subtitle">Decide qué funciones pueden usar los roles de tu empresa.</p></div></div>
<div class="company-permission-intro card"><i data-lucide="shield-check" aria-hidden="true"></i><p>Estos cambios solo afectan a tu empresa. Los permisos generales de la plataforma establecen el máximo disponible; aquí puedes desactivar accesos y volver a activarlos.</p></div>
<?php foreach (['success','error'] as $type): if ($message = flash($type)): ?><div class="alert alert-<?= $type === 'error' ? 'danger' : 'success' ?>"><?= e($message) ?></div><?php endif; endforeach; ?>
<?php if (!$ready): ?><div class="alert alert-warning">Primero instala la actualización de permisos de empresa en la base de datos.</div><?php else: ?>
<div class="company-permission-layout">
  <nav class="card company-permission-roles" aria-label="Roles de la empresa"><h2>Elige un rol</h2><p>Los cambios se aplicarán a las personas que tengan este rol en tu empresa.</p><?php foreach ($roles as $item): ?><a href="company-permissions.php?role=<?= (int)$item['id'] ?>" class="company-permission-role <?= (int)$item['id'] === $roleId ? 'is-active' : '' ?>" <?= (int)$item['id'] === $roleId ? 'aria-current="page"' : '' ?>><span><?= pm_role_caption($item['label']) ?></span><i data-lucide="chevron-right" aria-hidden="true"></i></a><?php endforeach; ?></nav>
  <div class="card company-permission-panel"><div class="company-permission-panel-head"><div><small>ACCESOS DEL ROL</small><h2><?= e($role['label'] ?? '') ?></h2><p>Activa o desactiva las funciones operativas de este rol.</p></div><span><?= count($permissions) ?> disponibles</span></div>
  <?php if (!$permissions): ?><p class="company-permission-empty">Este rol no tiene funciones operativas configuradas en la matriz general.</p><?php else: ?>
  <form method="post" action="actions/company-permissions.php"><input type="hidden" name="role_id" value="<?= $roleId ?>"><?= csrf_field() ?>
  <div class="company-permission-groups"><?php foreach ($groups as $module => $items): ?><section class="company-permission-group"><h3><?= pm_permission_label($module) ?></h3><div class="company-permission-options"><?php foreach ($items as $item): ?><label class="company-permission-option"><span><strong><?= pm_permission_label($module,$item['name']) ?></strong></span><input type="checkbox" name="allowed[]" value="<?= (int)$item['id'] ?>" <?= in_array((int)$item['id'], $restrictions, true) ? '' : 'checked' ?>><span class="company-permission-switch" aria-hidden="true"></span></label><?php endforeach; ?></div></section><?php endforeach; ?></div>
  <div class="company-permission-actions"><button class="btn btn-primary" type="submit" name="action" value="save">Guardar accesos</button><button class="btn btn-ghost" type="submit" name="action" value="reset" onclick="return confirm('¿Restaurar los permisos generales para este rol?')">Restaurar valores generales</button></div>
  </form><?php endif; ?></div>
</div>
<?php endif; ?>
<?php require __DIR__.'/partials/footer.php'; ?>
