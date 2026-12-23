<?php
/**
 * Permisos - matriz editable de accesos por rol para cada módulo.
 */
require_once __DIR__ . '/includes/boot.php';
require_login();
require_scope(company_wide_scope());
require_super_admin();

$user = $GLOBALS['current_user'];
$companyId = current_company_id();

// ---- Permisos (todos los módulos/permisos definidos) ----
$permissions = Database::query(
    "SELECT p.id, p.module, p.name
     FROM permissions p
     ORDER BY p.module ASC, FIELD(p.name,'ver','crear','editar','eliminar','asignar','revisar','descargar','calificar','gestionar','exportar','enviar') ASC"
);

// ---- Roles de empresa (editables) ----
$roles = Database::query(
    "SELECT id, label FROM roles WHERE is_company = 1 ORDER BY level DESC"
);

// ---- Super Admin (plataforma) para mostrar su columna ----
$superAdmin = Database::row("SELECT * FROM roles WHERE name = 'super_admin'");

// ---- Permisos asignados por rol ----
$permRoleSet = [];
foreach ($roles as $role) {
    $rows = Database::query(
        "SELECT permission_id FROM role_permission WHERE role_id = " . (int)$role['id']
    );
    $permRoleSet[$role['id']] = array_map(fn($r) => (int)$r['permission_id'], $rows);
}

if ($superAdmin) {
    $rows = Database::query(
        "SELECT permission_id FROM role_permission WHERE role_id = " . (int)$superAdmin['id']
    );
    $permRoleSet[$superAdmin['id']] = array_map(fn($r) => (int)$r['permission_id'], $rows);
}

$active_page = 'permissions';
$page_title = 'Permisos';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="page-header">
        <div>
          <h1>Permisos</h1>
          <p class="page-subtitle">Configuración global del proveedor. Los cambios de los roles de empresa afectan a todas las empresas.</p>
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
          <h3>Matriz de permisos</h3>
          <div style="display:flex;align-items:center;gap:16px">
            <span class="text-muted" style="display:flex;align-items:center;gap:6px"><span class="perm-check" style="color:#16a34a">&#10003;</span> Permitido</span>
            <span class="text-muted" style="display:flex;align-items:center;gap:6px"><span style="color:#cbd5e1">—</span> Sin acceso</span>
          </div>
        </div>
        <form method="post" action="actions/permissions.php">
          <?= csrf_field() ?>
          <div style="overflow-x:auto">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Módulo / Permiso</th>
                  <?php foreach ($roles as $role): ?>
                    <th style="text-align:center"><?= pm_role_caption($role['label']) ?></th>
                  <?php endforeach; ?>
                  <?php if ($superAdmin): ?>
                    <th style="text-align:center"><?= pm_role_caption($superAdmin['label']) ?></th>
                  <?php endif; ?>
                </tr>
              </thead>
              <tbody>
                <?php if (!$permissions): ?>
                  <tr><td colspan="<?= count($roles) + 2 ?>" class="text-muted">No hay permisos definidos en el sistema.</td></tr>
                <?php endif; ?>
                <?php foreach ($permissions as $perm): ?>
                  <?php $providerOnly = in_array($perm['module'] . '.' . $perm['name'], ['roles.gestionar', 'permisos.gestionar', 'equipo.gestionar', 'suscripcion.gestionar'], true); ?>
                  <tr>
                    <td>
                      <label style="font-weight:600"><?= pm_permission_label($perm['module']) ?></label>
                      <small class="text-muted" style="display:block"><?= pm_permission_label('', $perm['name']) ?></small>
                      <?php if ($providerOnly): ?><small class="text-muted" style="display:block">Solo proveedor</small><?php endif; ?>
                    </td>
                    <?php foreach ($roles as $role): ?>
                      <td style="text-align:center">
                        <input type="checkbox" class="perm-check-input" name="perm[<?= (int)$role['id'] ?>][]"
                               value="<?= (int)$perm['id'] ?>"
                               <?= $providerOnly ? 'disabled title="Solo proveedor"' : (in_array((int)$perm['id'], $permRoleSet[$role['id']] ?? [], true) ? 'checked' : '') ?>>
                      </td>
                    <?php endforeach; ?>
                    <?php if ($superAdmin): ?>
                      <td style="text-align:center">
                        <?php if (in_array((int)$perm['id'], $permRoleSet[$superAdmin['id']] ?? [], true)): ?>
                          <span style="color:#16a34a;font-weight:700">&#10003;</span>
                        <?php else: ?>
                          <span style="color:#cbd5e1">—</span>
                        <?php endif; ?>
                      </td>
                    <?php endif; ?>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="card-header" style="border-top:1px solid var(--border);padding-top:16px;margin-top:16px">
            <div style="display:flex;align-items:center;gap:12px;width:100%;justify-content:flex-end">
              <button id="clearAllBtn" type="button" class="btn btn-ghost" style="cursor:pointer">Limpiar selección</button>
              <button type="submit" class="btn btn-primary" style="cursor:pointer">Guardar cambios</button>
            </div>
          </div>
        </form>
      </div>

      <script>
        document.getElementById('clearAllBtn').addEventListener('click', function () {
          document.querySelectorAll('.perm-check-input').forEach(function (cb) { cb.checked = false; });
        });
      </script>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
