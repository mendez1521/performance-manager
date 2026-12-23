<?php
/**
 * Usuarios - administra cuentas y accesos de la empresa.
 * Conectada a la base de datos real.
 */
require_once __DIR__ . '/includes/boot.php';
require_login();
require_scope(company_wide_scope());
require_permission('usuarios.ver');

$user = $GLOBALS['current_user'];
$companyId = current_company_id();

// ---- Usuarios de la empresa (JOIN roles) ----
$users = Database::query(
    "SELECT u.id, u.name, u.email, u.avatar, u.is_active, u.last_login_at, u.role_id,
            r.label AS role_label,
            (SELECT e.department_id FROM employees e WHERE e.user_id = u.id LIMIT 1) AS department_id,
            (SELECT e.position_id FROM employees e WHERE e.user_id = u.id LIMIT 1) AS position_id,
            (SELECT COUNT(*) FROM employees e WHERE e.user_id = u.id) AS employee_links
     FROM users u
     LEFT JOIN roles r ON r.id = u.role_id
     WHERE u.company_id = ?
     ORDER BY u.name ASC",
    [$companyId]
);

// ---- Roles de empresa para el select del modal ----
$roles = Database::query(
    "SELECT id, label, level FROM roles WHERE is_company = 1 ORDER BY level DESC"
);

// ---- Departamentos (para el select del modal) ----
$departments = Database::query(
    "SELECT id, name FROM departments WHERE company_id = ? ORDER BY name",
    [$companyId]
);
$positions = Database::query('SELECT id,name,level,department_id FROM positions WHERE company_id=? ORDER BY level DESC,name', [$companyId]);

$active_page = 'users';
$page_title = 'Usuarios';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="page-header">
        <div>
          <h1>Usuarios</h1>
          <p class="page-subtitle">Administra las cuentas y accesos de tu plataforma</p>
        </div>
        <div class="page-actions">
          <?php if (can('usuarios.gestionar')): ?>
          <button class="btn btn-primary btn-small" onclick="openModal('userModal'); document.getElementById('userModal').querySelector('form').reset(); document.querySelector('#userModal input[name=action]').value='create'; document.querySelector('#userModal input[name=id]').value=''; document.querySelector('#userModal .modal-header h2').textContent='Nuevo usuario'"><i data-lucide="plus"></i> Nuevo usuario</button>
          <?php endif; ?>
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
          <span class="text-muted"><?= count($users) ?> usuarios</span>
        </div>

        <table class="data-table">
          <thead>
            <tr>
              <th>Usuario</th>
              <th>Rol</th>
              <th>Empresa</th>
              <th>Estado</th>
              <th>Último acceso</th>
              <th>Acciones</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$users): ?>
              <tr><td colspan="6" class="text-muted">No hay usuarios en esta empresa.</td></tr>
            <?php endif; ?>
            <?php foreach ($users as $u): ?>
              <tr>
                <td>
                  <div class="cell-user">
                    <?= person_avatar_html($u['name'], $u['avatar'] ?? '', 'avatar avatar-sm') ?>
                    <div>
                      <strong><?= e($u['name']) ?></strong>
                      <small><?= e($u['email']) ?></small>
                    </div>
                  </div>
                </td>
                <td><span class="badge badge-info"><?= pm_role_caption($u['role_label'] ?: '—') ?></span></td>
                <td><span class="badge badge-secondary"><?= (int)$u['employee_links'] ?> empl.</span></td>
                <td><?= $u['is_active'] ? '<span class="badge badge-success">Activo</span>' : '<span class="badge badge-warning">Inactivo</span>' ?></td>
                <td><?= e(fecha($u['last_login_at'], 'd M Y, H:i')) ?></td>
                <td>
<button class="btn-icon" title="Ver" data-view="true" data-edit="userModal" data-id="<?= (int)$u['id'] ?>" data-name="<?= e($u['name']) ?>" data-email="<?= e($u['email']) ?>" data-role_id="<?= (int)($u['role_id'] ?? 0) ?>" data-department_id="<?= (int)($u['department_id'] ?? 0) ?>" data-position_id="<?= (int)($u['position_id'] ?? 0) ?>" data-is_active="<?= (int)$u['is_active'] ?>"><i data-lucide="eye"></i></button>
                  <?php if (can('usuarios.gestionar')): ?>
                  <button class="btn-icon" title="Editar" data-edit="userModal" data-id="<?= (int)$u['id'] ?>" data-name="<?= e($u['name']) ?>" data-email="<?= e($u['email']) ?>" data-role_id="<?= (int)($u['role_id'] ?? 0) ?>" data-department_id="<?= (int)($u['department_id'] ?? 0) ?>" data-position_id="<?= (int)($u['position_id'] ?? 0) ?>" data-is_active="<?= (int)$u['is_active'] ?>"><i data-lucide="pencil"></i></button>
                  <button type="button" class="btn btn-ghost btn-small" title="Asignar nueva contraseña" aria-label="Asignar nueva contraseña a <?= e($u['name']) ?>" data-reset-password data-id="<?= (int)$u['id'] ?>" data-name="<?= e($u['name']) ?>"><i data-lucide="key-round"></i> Contraseña</button>
                  <button class="btn-icon" title="Eliminar" data-delete="actions/users.php" data-id="<?= (int)$u['id'] ?>" data-msg="<?= e('¿Eliminar al usuario "' . $u['name'] . '"? Esta acción no se puede deshacer.') ?>"><i data-lucide="trash-2"></i></button>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

  <div class="modal-overlay" id="userModal">
    <div class="modal">
      <div class="modal-header">
        <h2 data-create-title="Nuevo usuario" data-edit-title="Editar usuario">Nuevo usuario</h2>
        <button class="modal-close" onclick="closeModal('userModal')"><i data-lucide="x"></i></button>
      </div>
      <form class="modal-body" method="post" action="actions/users.php">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="">
        <input type="hidden" name="action" value="create">
        <div class="form-row">
          <div class="form-group">
            <label>Nombre</label>
            <input type="text" class="form-input" name="name" placeholder="Ej: María López">
          </div>
          <div class="form-group">
            <label>Correo electrónico</label>
            <input type="email" class="form-input" name="email" placeholder="maria@empresa.com">
          </div>
        </div>
        <div class="form-group"><label>Posición</label><select class="form-select" name="position_id"><option value="0">Sin posición</option><?php foreach ($positions as $p): ?><option value="<?= (int)$p['id'] ?>" data-level="<?= (int)$p['level'] ?>" data-department="<?= (int)($p['department_id'] ?? 0) ?>"><?= e($p['name']) ?> · Nivel <?= (int)$p['level'] ?></option><?php endforeach; ?></select><small class="text-muted">Al elegir una posición, su nivel determina el rol principal. Las asignaciones de otros departamentos conservan su propio nivel.</small></div>
        <div class="form-group">
          <label>Contraseña inicial o nueva</label>
          <input type="password" class="form-input" name="password" data-edit-clear autocomplete="new-password" minlength="8" maxlength="128" placeholder="Deja vacío para conservarla al editar">
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Rol</label>
            <select class="form-select" name="role_id">
              <option value="0">Seleccionar...</option>
              <?php foreach ($roles as $r): ?>
                <option value="<?= (int)$r['id'] ?>" data-level="<?= (int)$r['level'] ?>" data-locale-source="<?= e(pm_role_source((string)$r['label']) ?? $r['label']) ?>"><?= e($r['label']) ?></option>
              <?php endforeach; ?>
            </select>
            <small class="text-muted">Si eliges una posición, el sistema asigna automáticamente el rol de su nivel.</small>
          </div>
          <div class="form-group">
            <label>Departamento principal</label>
            <select class="form-select" name="department_id">
              <option value="0">Seleccionar...</option>
              <?php foreach ($departments as $d): ?>
                <option<?= pm_department_attrs($d['name'] ?? null) ?> value="<?= (int)$d['id'] ?>"><?= e($d['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="form-group">
          <label>
            <input type="checkbox" name="is_active" value="1" checked> Activo
          </label>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('userModal')">Cancelar</button>
          <button type="submit" class="btn btn-primary btn-small">Guardar usuario</button>
        </div>
      </form>
    </div>
  </div>
  <div class="modal-overlay" id="userPasswordModal">
    <div class="modal" style="max-width:470px">
      <div class="modal-header"><h2>Restablecer contraseña</h2><button type="button" class="modal-close" onclick="closeModal('userPasswordModal')" aria-label="Cerrar"><i data-lucide="x"></i></button></div>
      <form class="modal-body" method="post" action="actions/users.php" autocomplete="off">
        <?= csrf_field() ?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="id" value="">
        <p class="text-muted">Establece una nueva contraseña para <strong data-reset-name></strong>. La contraseña anterior no se puede ver.</p>
        <div class="form-group"><label for="admin-new-password">Nueva contraseña</label><input id="admin-new-password" type="password" name="password" class="form-input" autocomplete="new-password" minlength="8" maxlength="128" required><small>Mínimo 8 caracteres.</small></div>
        <div class="form-group"><label for="admin-confirm-password">Confirmar contraseña</label><input id="admin-confirm-password" type="password" name="confirm_password" class="form-input" autocomplete="new-password" minlength="8" maxlength="128" required></div>
        <label class="password-visibility" style="display:flex;align-items:center;gap:8px;margin:8px 0 18px;font-size:13px"><input type="checkbox" data-show-reset-password> Mostrar la nueva contraseña mientras la escribo</label>
        <div class="modal-footer"><button type="button" class="btn btn-ghost btn-small" onclick="closeModal('userPasswordModal')">Cancelar</button><button type="submit" class="btn btn-primary btn-small">Guardar nueva contraseña</button></div>
      </form>
    </div>
  </div>
<script>
document.getElementById('userModal')?.addEventListener('change', function(event) {
  if (event.target.name !== 'position_id') return;
  const position = event.target.selectedOptions[0];
  if (!position?.value || position.value === '0') return;
  const role = this.querySelector('[name="role_id"]');
  const matching = [...role.options].find(option => option.dataset.level === position.dataset.level);
  if (matching) role.value = matching.value;
  const department = this.querySelector('[name="department_id"]');
  if (position.dataset.department && position.dataset.department !== '0') department.value = position.dataset.department;
});
</script>
<?php require_once __DIR__ . '/partials/footer.php'; ?>

