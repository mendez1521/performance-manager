<?php
/**
 * Puestos - define puestos y niveles de la organización.
 * Conectada a la base de datos real.
 */
require_once __DIR__ . '/includes/boot.php';
require_login();
require_permission('puestos.ver');

$user = $GLOBALS['current_user'];
$companyId = current_company_id();
$departmentOptionsScope = department_options_sql('id');
$departmentAliasScope = department_options_sql('d.id');
require_scope(company_wide_scope() || managed_department_id() > 0);
$departmentScope = company_wide_scope() ? '' : ' AND d.id = '.managed_department_id();
$positionScope = company_wide_scope() ? '' : ' AND p.department_id = '.managed_department_id();

// ---- Mapa de nivel -> etiqueta ----
$levelMap = [
    5 => 'Ejecutivo',
    4 => 'Director',
    3 => 'Jefe de departamento',
    2 => 'Líder de proyecto',
    1 => 'Supervisor',
    0 => 'Colaborador',
];

// ---- Departamentos (select del modal) ----
$departments = Database::query(
    "SELECT id, name FROM departments WHERE company_id = $companyId AND $departmentOptionsScope ORDER BY name"
);

// ---- Puestos con depto y count de empleados asignados ----
$positions = Database::query(
    "SELECT p.id, p.name, p.level, p.responsibilities, p.department_id,
            d.name AS department_name,
            (SELECT COUNT(*) FROM employees e WHERE e.position_id = p.id) AS assigned
     FROM positions p
     LEFT JOIN departments d ON d.id = p.department_id
     WHERE p.company_id = $companyId$positionScope
     ORDER BY p.level DESC, p.name ASC"
);

$active_page = 'positions';
$page_title = 'Puestos';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="page-header">
        <div>
          <h1>Puestos</h1>
          <p class="page-subtitle">Define los puestos y niveles de tu organización</p>
        </div>
<div class="page-actions">
          <?php if (can('puestos.gestionar')): ?>
          <button type="button" class="btn btn-primary btn-small" data-position-create><i data-lucide="plus"></i> Crear puesto con nivel</button>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($f = flash('success')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#dcfce7;color:#16a34a;border-radius:10px;padding:12px;display:block"><?= e($f) ?></div>
      <?php endif; ?>
      <?php if ($err = flash('error')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#fee2e2;color:#dc2626;border-radius:10px;padding:12px;display:block"><?= e($err) ?></div>
      <?php endif; ?>

      <div class="position-guide card">
        <div><strong>Jerarquía de puestos</strong><p class="text-muted">Asigna un nivel a cada puesto para ordenar la estructura de la empresa. Puedes cambiarlo después con «Editar puesto».</p></div>
        <div class="position-guide-levels"><?php foreach ($levelMap as $number => $label): ?><span><b><?= $number ?></b><?= e($label) ?></span><?php endforeach; ?></div>
        <small>El nivel de la posición determina el rango principal cuando se asigna a una persona. En otros departamentos, cada asignación conserva su propio contexto. Los perfiles de puesto solo describen funciones.</small>
      </div>

      <div class="card">
        <div class="card-header">
          <span class="text-muted"><?= count($positions) ?> puestos</span>
        </div>
        <div class="table-responsive positions-table-wrap"><table class="data-table positions-table">
          <thead><tr><th>Puesto</th><th>Nivel</th><th>Departamento</th><th>Responsabilidades</th><th>Empleados asignados</th><th>Acciones</th></tr></thead>
          <tbody>
            <?php if (!$positions): ?><tr><td colspan="6" class="text-muted">No hay puestos definidos.</td></tr><?php endif; ?>
            <?php foreach ($positions as $p): $label = $levelMap[(int)$p['level']] ?? ('Nivel ' . (int)$p['level']); ?>
              <tr>
                <td><div class="cell-user"><span class="avatar avatar-sm"><?= e(initials($p['name'])) ?></span><strong><?= e($p['name']) ?></strong></div></td>
                <td><span class="badge badge-info position-level-badge">Nivel <?= (int)$p['level'] ?> · <?= e($label) ?></span></td>
                <td<?= pm_department_attrs($p['department_name'] ?? null) ?>><?= e($p['department_name'] ?: '—') ?></td>
                <td class="position-responsibilities"><?php if (trim((string)($p['responsibilities'] ?? '')) !== ''): ?><details class="position-description"><summary><?= e(mb_strimwidth(trim((string)$p['responsibilities']), 0, 110, '…')) ?></summary><div><?= nl2br(e($p['responsibilities'])) ?></div></details><?php else: ?>—<?php endif; ?></td>
                <td><?= (int)$p['assigned'] ?></td>
                <td><?php if (can('puestos.gestionar')): ?><div class="position-table-actions"><button type="button" class="btn btn-ghost btn-small position-edit" data-edit="positionModal" data-id="<?= (int)$p['id'] ?>" data-name="<?= e($p['name']) ?>" data-level="<?= (int)$p['level'] ?>" data-department_id="<?= (int)($p['department_id'] ?? 0) ?>" data-responsibilities="<?= e($p['responsibilities'] ?? '') ?>"><i data-lucide="pencil"></i> Editar</button><button class="btn-icon" title="Eliminar" aria-label="Eliminar puesto" data-delete="actions/positions.php" data-id="<?= (int)$p['id'] ?>" data-msg="<?= e('¿Eliminar el puesto "' . $p['name'] . '"?') ?>"><i data-lucide="trash-2"></i></button></div><?php endif; ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
      </div>

  <div class="modal-overlay" id="positionModal">
    <div class="modal position-modal">
      <div class="modal-header">
        <h2>Nuevo puesto</h2>
        <button class="modal-close" onclick="closeModal('positionModal')"><i data-lucide="x"></i></button>
      </div>
      <form class="modal-body" method="post" action="actions/positions.php">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="">
        <input type="hidden" name="action" value="create">
        <div class="form-group">
          <label for="position-name">Nombre del puesto</label>
          <input id="position-name" type="text" class="form-input" name="name" maxlength="80" placeholder="Ej: Desarrollador senior" required>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label for="position-level">Nivel del puesto</label>
            <select id="position-level" class="form-select" name="level" required>
              <?php foreach (array_reverse($levelMap, true) as $number => $label): ?><option value="<?= $number ?>">Nivel <?= $number ?> · <?= e($label) ?></option><?php endforeach; ?>
            </select>
            <small class="text-muted">Orden jerárquico del puesto, del 0 al 5.</small>
          </div>
          <div class="form-group">
            <label>Departamento</label>
            <select class="form-select" name="department_id">
              <option value="0">Seleccionar...</option>
              <?php foreach ($departments as $d): ?>
                <option<?= pm_department_attrs($d['name'] ?? null) ?> value="<?= (int)$d['id'] ?>"><?= e($d['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
        <div class="form-group">
          <label>Responsabilidades</label>
          <textarea class="form-input" rows="3" name="responsibilities" placeholder="Describe las responsabilidades del puesto"></textarea>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('positionModal')">Cancelar</button>
          <button type="submit" class="btn btn-primary btn-small">Guardar puesto</button>
        </div>
      </form>
    </div>
  </div>
<?php require_once __DIR__ . '/partials/footer.php'; ?>

