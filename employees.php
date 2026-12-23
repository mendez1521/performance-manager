<?php
/**
 * Empleados - lista del equipo de la organización.
 * Conectada a la base de datos real.
 */
require_once __DIR__ . '/includes/boot.php';
require_login();
require_permission('empleados.ver');

$user = $GLOBALS['current_user'];
$companyId = current_company_id();
$countScope = employee_scope_sql('employees.id');
$employeeOptionsScope = employee_scope_sql('e.id');
$departmentOptionsScope = department_options_sql('id');

// ---- Filtro por departamento (GET) ----
$filterDept = isset($_GET['department_id']) ? (int)$_GET['department_id'] : 0;

// ---- Stat cards con counts reales ----
$totalEmployees = (int)Database::value("SELECT COUNT(*) FROM employees WHERE company_id = ? AND $countScope", [$companyId]);
$activeEmployees = (int)Database::value("SELECT COUNT(*) FROM employees WHERE company_id = ? AND status='active' AND $countScope", [$companyId]);
$inReviewEmployees = (int)Database::value("SELECT COUNT(*) FROM employees WHERE company_id = ? AND status='in_review' AND $countScope", [$companyId]);
$departmentsCount = (int)Database::value("SELECT COUNT(*) FROM departments WHERE company_id = ? AND $departmentOptionsScope", [$companyId]);

// ---- Departamentos (para filtros y select del modal) ----
$departments = Database::query(
    "SELECT id, name FROM departments WHERE company_id = ? AND $departmentOptionsScope ORDER BY name", [$companyId]
);

// ---- Empleados con joins reales ----
$where = "WHERE e.company_id = ?";
$where .= ' AND ' . employee_scope_sql('e.id');
$params = [$companyId];
if ($filterDept > 0) {
    $where .= " AND e.department_id = ?";
    $params[] = $filterDept;
}

$employees = Database::query(
    "SELECT e.id, e.status, e.department_id, e.position_id, e.supervisor_id,
            u.name, u.email, u.avatar,
            d.name AS department_name,
            p.name AS position_name,
            su.name AS supervisor_name
     FROM employees e
     LEFT JOIN users u ON u.id = e.user_id
     LEFT JOIN departments d ON d.id = e.department_id
     LEFT JOIN positions p ON p.id = e.position_id
     LEFT JOIN employees se ON se.id = e.supervisor_id
     LEFT JOIN users su ON su.id = se.user_id
     $where
     ORDER BY u.name ASC",
    $params
);

// ---- Empleados para el select de supervisor ----
$supervisors = Database::query(
    "SELECT e.id, u.name
     FROM employees e
     JOIN users u ON u.id = e.user_id
     WHERE e.company_id = ? AND $employeeOptionsScope
     ORDER BY u.name",
    [$companyId]
);

// ---- Puestos disponibles (para asignar al empleado) ----
$positions = Database::query(
    "SELECT p.id, p.name, d.name AS department_name
     FROM positions p
     LEFT JOIN departments d ON d.id = p.department_id
     WHERE p.company_id = ?
     ORDER BY p.name ASC",
    [$companyId]
);

$active_page = 'employees';
$page_title = 'Empleados';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="page-header">
        <div>
          <h1>Empleados</h1>
          <p class="page-subtitle">Gestiona el equipo de tu organización</p>
        </div>
        <div class="page-actions">
          <?php if ((company_wide_scope() && can('empleados.crear'))): ?>
          <button class="btn btn-primary btn-small" onclick="openModal('employeeModal'); document.getElementById('employeeModal').querySelector('form').reset(); document.querySelector('#employeeModal input[name=action]').value='create'; document.querySelector('#employeeModal input[name=id]').value=''; document.querySelector('#employeeModal .modal-header h2').textContent='Nuevo empleado'">+ Nuevo empleado</button>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($f = flash('success')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#dcfce7;color:#16a34a;border-radius:10px;padding:12px;display:block"><?= e($f) ?></div>
      <?php endif; ?>
      <?php if ($err = flash('error')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#fee2e2;color:#dc2626;border-radius:10px;padding:12px;display:block"><?= e($err) ?></div>
      <?php endif; ?>

      <div class="stats-cards">
        <div class="stat-card">
          <div class="stat-icon blue"><i data-lucide="users"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $totalEmployees ?></span>
            <span class="stat-label">Empleados totales</span>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon green"><i data-lucide="user-check"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $activeEmployees ?></span>
            <span class="stat-label">Activos</span>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon orange"><i data-lucide="clock"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $inReviewEmployees ?></span>
            <span class="stat-label">En revisión</span>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon purple"><i data-lucide="boxes"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $departmentsCount ?></span>
            <span class="stat-label">Departamentos</span>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-header">
          <form data-live-filter class="filter-group" method="get" action="employees.php" style="flex-wrap:wrap">
            <select class="form-select form-select-sm" name="department_id">
              <option value="0">Todos los departamentos</option>
              <?php foreach ($departments as $d): ?>
                <option<?= pm_department_attrs($d['name'] ?? null) ?> value="<?= (int)$d['id'] ?>" <?= $filterDept === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <input type="submit" value="Filtrar" style="display:none">
          </form>
          <span class="text-muted"><?= count($employees) ?> empleados</span>
        </div>

        <table class="data-table">
          <thead>
            <tr>
              <th>Empleado</th>
              <th>Departamento principal</th>
              <th>Puesto principal</th>
              <th>Supervisor principal</th>
              <th>Estado</th>
              <th>Acciones</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$employees): ?>
              <tr><td colspan="6" class="text-muted">No hay empleados con este filtro.</td></tr>
            <?php endif; ?>
            <?php foreach ($employees as $emp): ?>
              <tr>
                <td>
                  <div class="cell-user">
                    <?= person_avatar_html($emp['name'], $emp['avatar'] ?? '', 'avatar avatar-sm') ?>
                    <div>
                      <strong><?= e($emp['name']) ?></strong>
                      <small><?= e($emp['email']) ?></small>
                    </div>
                  </div>
                </td>
                <td<?= pm_department_attrs($emp['department_name'] ?? null) ?>><?= e($emp['department_name'] ?: '—') ?></td>
                <td><?= e($emp['position_name'] ?: '—') ?></td>
                <td><?= e($emp['supervisor_name'] ?: '—') ?></td>
                <td><?= badge($emp['status']) ?></td>
                <td>
<a class="btn-icon" title="Ver perfil" href="employee_profile.php?id=<?= (int)$emp['id'] ?>"><i data-lucide="eye"></i></a>
<a class="btn btn-small" href="employee-assignments.php?id=<?= (int)$emp['id'] ?>">Asignaciones</a>
                  <?php if (can_reset_employee_password((int)$emp['id'])): ?>
                  <button type="button" class="btn-icon" title="Restablecer contraseña" aria-label="Restablecer contraseña de <?= e($emp['name']) ?>" data-reset-employee-password data-id="<?= (int)$emp['id'] ?>" data-name="<?= e($emp['name']) ?>"><i data-lucide="key-round"></i></button>
                  <?php endif; ?>
                  <?php if ((company_wide_scope() && can('empleados.editar'))): ?>
                  <button class="btn-icon" title="Editar" data-edit="employeeModal" data-id="<?= (int)$emp['id'] ?>" data-name="<?= e($emp['name']) ?>" data-email="<?= e($emp['email']) ?>" data-department_id="<?= (int)($emp['department_id'] ?? 0) ?>" data-position_id="<?= (int)($emp['position_id'] ?? 0) ?>" data-supervisor_id="<?= (int)($emp['supervisor_id'] ?? 0) ?>"><i data-lucide="pencil"></i></button>
                  <?php endif; ?>
                  <?php if ((company_wide_scope() && can('empleados.eliminar'))): ?>
                  <button class="btn-icon" title="Eliminar" data-delete="actions/employees.php" data-id="<?= (int)$emp['id'] ?>" data-msg="<?= e('¿Eliminar al empleado "' . $emp['name'] . '"?') ?>"><i data-lucide="trash-2"></i></button>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

  <div class="modal-overlay" id="employeePasswordModal">
    <div class="modal">
      <div class="modal-header"><h2>Restablecer contraseña</h2><button type="button" class="modal-close" onclick="closeModal('employeePasswordModal')" aria-label="Cerrar"><i data-lucide="x"></i></button></div>
      <form class="modal-body" method="post" action="actions/reset-employee-password.php">
        <?= csrf_field() ?><input type="hidden" name="employee_id" value="">
        <p class="text-muted">Asignarás una nueva contraseña a <strong data-reset-name></strong>. La anterior no se puede ver.</p>
        <div class="form-group"><label>Nueva contraseña</label><input type="password" name="password" class="form-input" autocomplete="new-password" minlength="8" maxlength="128" required></div>
        <div class="form-group"><label>Confirmar contraseña</label><input type="password" name="password_confirm" class="form-input" autocomplete="new-password" minlength="8" maxlength="128" required></div>
        <label class="password-visibility" style="display:flex;align-items:center;gap:8px;margin:8px 0 18px;font-size:13px"><input type="checkbox" data-show-reset-password> Mostrar mientras escribo</label>
        <div class="modal-footer"><button type="button" class="btn btn-ghost btn-small" onclick="closeModal('employeePasswordModal')">Cancelar</button><button type="submit" class="btn btn-primary btn-small">Guardar nueva contraseña</button></div>
      </form>
    </div>
  </div>

  <div class="modal-overlay" id="employeeModal">
    <div class="modal">
      <div class="modal-header">
        <h2>Nuevo empleado</h2>
        <button class="modal-close" onclick="closeModal('employeeModal')"><i data-lucide="x"></i></button>
      </div>
      <form class="modal-body" method="post" action="actions/employees.php">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="">
        <input type="hidden" name="action" value="create">
        <div class="form-row">
          <div class="form-group">
            <label>Nombre completo</label>
            <input type="text" class="form-input" name="name" placeholder="Ej: Juan Pérez">
          </div>
          <div class="form-group">
            <label>Correo electrónico</label>
            <input type="email" class="form-input" name="email" placeholder="juan@empresa.com">
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Contraseña de acceso</label>
            <input type="text" class="form-input" name="password" placeholder="Mínimo 8 caracteres" autocomplete="new-password" data-edit-clear>
            <small class="text-muted">Se la entregas al colaborador. Al editar, déjala vacía para no cambiarla.</small>
          </div>
          <div class="form-group">
            <label>Confirmar contraseña</label>
            <input type="text" class="form-input" name="password_confirm" placeholder="Repite la contraseña" autocomplete="new-password" data-edit-clear>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label>Departamento principal</label>
            <select class="form-select" name="department_id">
              <option value="0">Seleccionar...</option>
              <?php foreach ($departments as $d): ?>
                <option<?= pm_department_attrs($d['name'] ?? null) ?> value="<?= (int)$d['id'] ?>"><?= e($d['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
<div class="form-group">
            <label>Puesto principal</label>
            <select class="form-select" name="position_id" id="empPositionSelect">
              <option value="0">Seleccionar... (o crea uno nuevo)</option>
              <?php foreach ($positions as $p): ?>
                <option<?= pm_department_attrs($p['department_name'] ?? null) ?> value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?><?= $p['department_name'] ? ' — ' . e($p['department_name']) : '' ?></option>
              <?php endforeach; ?>
              <option value="__new__">+ Crear nuevo puesto...</option>
            </select>
            <input type="text" class="form-input" name="position_name" id="empPositionName" placeholder="Nombre del nuevo puesto" style="display:none;margin-top:8px">
          </div>
        </div>
        <div class="form-group">
          <label>Supervisor principal</label>
          <select class="form-select" name="supervisor_id">
            <option value="0">Seleccionar...</option>
            <?php foreach ($supervisors as $s): ?>
              <option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('employeeModal')">Cancelar</button>
          <button type="submit" class="btn btn-primary btn-small">Guardar empleado</button>
        </div>
      </form>
    </div>
  </div>
<?php require_once __DIR__ . '/partials/footer.php'; ?>

