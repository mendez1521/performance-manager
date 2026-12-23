<?php
/**
 * Roles - niveles de jerarquía y acceso de la organización.
 * Conectada a la base de datos real.
 */
require_once __DIR__ . '/includes/boot.php';
require_login();
require_scope(company_wide_scope());
require_super_admin();

$user = $GLOBALS['current_user'];
$companyId = current_company_id();

// ---- Roles de la empresa (is_company=1) ----
$roles = Database::query(
    "SELECT r.*,
            (SELECT COUNT(*) FROM users u WHERE u.role_id = r.id) AS user_count
     FROM roles r
     WHERE r.is_company = 1
     ORDER BY r.level DESC"
);

// ---- Super Admin (plataforma) para la jerarquía ----
$superAdmin = Database::row("SELECT * FROM roles WHERE name = 'super_admin'");

// ---- Permisos por rol (role_permission JOIN permissions) ----
$rolePerms = [];
foreach ($roles as $role) {
    $perms = Database::query(
        "SELECT p.module, p.name
         FROM role_permission rp
         JOIN permissions p ON p.id = rp.permission_id
         WHERE rp.role_id = " . (int)$role['id'] . "
         ORDER BY p.module, p.name"
    );
    $rolePerms[$role['id']] = $perms;
}

$active_page = 'roles';
$page_title = 'Roles';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="page-header">
        <div>
          <h1>Roles</h1>
          <p class="page-subtitle">Define los niveles de jerarquía y acceso de la organización</p>
        </div>
      </div>

      <?php if ($f = flash('success')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#dcfce7;color:#16a34a;border-radius:10px;padding:12px;display:block"><?= e($f) ?></div>
      <?php endif; ?>
      <?php if ($err = flash('error')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#fee2e2;color:#dc2626;border-radius:10px;padding:12px;display:block"><?= e($err) ?></div>
      <?php endif; ?>

      <div class="card">
        <div class="card-header">
          <h3>Jerarquía de roles</h3>
          <span class="text-muted">De menor a mayor nivel dentro de la empresa</span>
        </div>
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
          <?php $ordered = array_reverse($roles); ?>
          <?php foreach ($ordered as $i => $role): ?>
            <?php if ($i > 0): ?>
              <i data-lucide="chevron-right" style="color:#cbd5e1"></i>
            <?php endif; ?>
            <span class="badge badge-secondary"><?= pm_role_caption($role['label']) ?></span>
          <?php endforeach; ?>
        </div>
        <?php if ($superAdmin): ?>
          <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-top:6px">
            <span class="text-muted">Nivel plataforma:</span>
            <i data-lucide="chevron-right" style="color:#cbd5e1"></i>
            <span class="badge badge-primary"><?= pm_role_caption($superAdmin['label']) ?></span>
            <span class="text-muted">— administra todo el SaaS y todas las empresas</span>
          </div>
        <?php endif; ?>
      </div>

      <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin:22px 0">
        <?php foreach ($roles as $role): ?>
          <div class="card" style="padding:20px">
            <span class="stat-icon blue"><i data-lucide="shield"></i></span>
            <h3 style="font-size:16px"><?= pm_role_caption($role['label']) ?></h3>
            <p class="text-muted" style="font-size:13px">Nivel <?= (int)$role['level'] + 1 ?> de jerarquía (nivel <?= (int)$role['level'] ?>). <?= (int)$role['user_count'] ?> usuario(s).</p>
            <div style="margin-top:10px">
              <?php if (!empty($rolePerms[$role['id']])): ?>
                <?php foreach ($rolePerms[$role['id']] as $perm): ?>
                  <span class="badge badge-secondary"><?= pm_permission_label($perm['module']) ?></span>
                <?php endforeach; ?>
              <?php else: ?>
                <span class="badge badge-secondary">Sin permisos asignados</span>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="card">
        <div class="card-header">
          <h3>Roles del sistema</h3>
          <span class="text-muted"><?= count($roles) ?> roles de empresa</span>
        </div>
        <table class="data-table">
          <thead>
            <tr>
              <th>Rol</th>
              <th>Nivel</th>
              <th>Usuarios</th>
              <th>Permisos</th>
              <th>Acciones</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$roles): ?>
              <tr><td colspan="5" class="text-muted">No hay roles de empresa.</td></tr>
            <?php endif; ?>
            <?php foreach ($roles as $role): ?>
              <tr>
                <td>
                  <div class="cell-user">
                    <span class="avatar avatar-sm"><i data-lucide="shield"></i></span>
                    <div>
                      <strong><?= pm_role_caption($role['label']) ?></strong>
                      <?php if (pm_role_caption($role['name']) !== pm_role_caption($role['label'])): ?><small><?= pm_role_caption($role['name']) ?></small><?php endif; ?>
                    </div>
                  </div>
                </td>
                <td><span class="badge badge-info">Nivel <?= (int)$role['level'] + 1 ?></span></td>
                <td><span class="badge badge-secondary"><?= (int)$role['user_count'] ?></span></td>
                <td>
                  <?php $perms = $rolePerms[$role['id']] ?? []; ?>
                  <small class="text-muted"><?= count($perms) ?> permiso(s)</small>
                </td>
                <td>
<button class="btn-icon" title="Editar" data-edit="roleModal" data-id="<?= (int)$role['id'] ?>" data-label="<?= e($role['label']) ?>" data-level="<?= (int)$role['level'] ?>"><i data-lucide="pencil"></i></button>
                  <button class="btn-icon" title="Eliminar" data-delete="actions/roles.php" data-id="<?= (int)$role['id'] ?>" data-msg="<?= e('¿Eliminar el rol "' . $role['label'] . '"?') ?>"><i data-lucide="trash-2"></i></button>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

  <div class="modal-overlay" id="roleModal">
    <div class="modal">
      <div class="modal-header">
        <h2>Editar rol</h2>
        <button class="modal-close" onclick="closeModal('roleModal')"><i data-lucide="x"></i></button>
      </div>
      <form class="modal-body" method="post" action="actions/roles.php">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="">
        <input type="hidden" name="action" value="update">
        <div class="form-group">
          <label>Etiqueta</label>
          <input type="text" class="form-input" name="label" placeholder="Ej: Gerente de equipo">
        </div>
        <div class="form-group">
          <label>Nivel</label>
          <select class="form-select" name="level">
            <option value="0" data-pm-key="ui.employee_2"><?= e(pm_text('ui.employee_2')) ?></option>
            <option value="1" data-pm-key="role.default5"><?= e(pm_text('role.default5')) ?></option>
            <option value="2" data-pm-key="ui.project_leader"><?= e(pm_text('ui.project_leader')) ?></option>
            <option value="3" data-pm-key="ui.department_manager"><?= e(pm_text('ui.department_manager')) ?></option>
            <option value="4" data-pm-key="ui.director"><?= e(pm_text('ui.director')) ?></option>
            <option value="5" data-pm-key="ui.executive"><?= e(pm_text('ui.executive')) ?></option>
          </select>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('roleModal')">Cancelar</button>
          <button type="submit" class="btn btn-primary btn-small">Guardar rol</button>
        </div>
      </form>
    </div>
  </div>
<?php require_once __DIR__ . '/partials/footer.php'; ?>

