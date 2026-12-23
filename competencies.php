<?php
/**
 * Competencias - matriz, perfil por empleado y catálogo.
 * Conectada a la base de datos real.
 */
require_once __DIR__ . '/includes/boot.php';
require_login();
require_permission('competencias.ver');

$user = $GLOBALS['current_user'];
$companyId = current_company_id();

// Alcance personal: Employee/Manager ven solo sus competencias
$scope = '';
if (personal_scope()) {
    $scope = ' AND cs.employee_id = ' . my_employee_id();
}

// ---- Catálogo de competencias definidas ----
$competencies = Database::query(
    "SELECT id, name, type, description, evaluated_by
     FROM competencies WHERE company_id = $companyId ORDER BY name"
);

// ---- Cargos y sus competencias asígnadas (position_competencies) ----
$positions = Database::query(
    "SELECT id, name FROM positions WHERE company_id = $companyId ORDER BY name"
);
$positionComps = [];
if ($positions) {
    $ids = implode(',', array_column($positions, 'id'));
    $rows = Database::query(
        "SELECT position_id, competency_id FROM position_competencies WHERE position_id IN ($ids)"
    );
    foreach ($rows as $r) {
        $positionComps[$r['position_id']][] = (int)$r['competency_id'];
    }
}

// ---- Mapa posición -> competencias para filtrar por empleado ----
// Un empleado hereda el conjunto de competencias de su cargo.
$employeePosComps = [];
if (!$scope) { // solo nivel sin personal_scope puede usar el mapa completo
    $rows = Database::query(
        "SELECT emp.id AS employee_id, emp.position_id
         FROM employees emp WHERE emp.company_id = $companyId AND emp.position_id IS NOT NULL"
    );
    foreach ($rows as $r) {
        $pid = (int)$r['position_id'];
        $employeePosComps[(int)$r['employee_id']] = isset($positionComps[$pid]) ? $positionComps[$pid] : [];
    }
}

// ---- Scores por empleado (competency_scores) ----
$scores = Database::query(
    "SELECT cs.score, cs.competency_id, c.name AS comp_name,
            u.name AS employee_name, u.avatar AS employee_avatar, d.name AS department_name,
            p.name AS position_name, emp.id AS employee_id
     FROM competency_scores cs
     JOIN employees emp ON emp.id = cs.employee_id
     JOIN users u ON u.id = emp.user_id
     JOIN competencies c ON c.id = cs.competency_id
     LEFT JOIN departments d ON d.id = emp.department_id
     LEFT JOIN positions p ON p.id = emp.position_id
     WHERE emp.company_id = $companyId$scope
     ORDER BY u.name, c.name"
);

// Agrupar por empleado y filtrar solo las competencias de su cargo
$byEmployee = [];
foreach ($scores as $s) {
    $eid = (int)$s['employee_id'];
    $valid = isset($employeePosComps[$eid])
        ? in_array((int)$s['competency_id'], $employeePosComps[$eid])
        : true; // sin cargo asignado o scope personal: mostrar todas
    if (!$valid) continue;
    $byEmployee[$s['employee_name']][] = $s;
}

$avatarColors = ['#dbeafe','#fce7f3','#dcfce7','#f5f3ff','#fef3c7','#e0e7ff'];

$active_page = 'competencies';
$page_title = 'Competencias';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="page-header">
        <div>
          <h1>Competencias</h1>
          <p class="page-subtitle">Mide fortalezas y áreas de mejora del equipo</p>
        </div>
<div class="page-actions">
          <?php if (can('competencias.gestionar')): ?>
            <button class="btn btn-outline btn-small" style="width:auto" onclick="compCreate()">+ Nueva competencia</button>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($f = flash('success')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#dcfce7;color:#16a34a;border-radius:10px;padding:12px;display:block"><?= e($f) ?></div>
      <?php endif; ?>
      <?php if ($err = flash('error')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#fee2e2;color:#dc2626;border-radius:10px;padding:12px;display:block"><?= e($err) ?></div>
      <?php endif; ?>

<div class="competency-tabs">
        <button class="tab active" data-tab="employees">Por empleado</button>
        <button class="tab" data-tab="catalog">Catálogo</button>
        <?php if (can('competencias.gestionar')): ?>
        <button class="tab" data-tab="positions">Por cargo</button>
        <?php endif; ?>
      </div>

      <div class="tab-content active" id="tab-employees">
        <div class="employee-competency-cards">
          <?php if (!$byEmployee): ?>
            <div class="card"><div class="card-header"><h3>Sin puntuaciones registradas</h3></div><p class="text-muted" style="padding:0 24px 24px">Aún no se han registrado puntuaciones de competencias para los empleados.</p></div>
          <?php endif; ?>
          <?php foreach ($byEmployee as $name => $list): ?>
            <div class="card">
              <div class="card-header">
                <div class="cell-user"><?= person_avatar_html($name, $list[0]['employee_avatar'] ?? '') ?><div><strong><?= e($name) ?></strong><small<?= pm_department_attrs($list[0]['department_name'] ?? null) ?>><?= pm_role_caption($list[0]['position_name'] ?: '—') ?><?php if ($list[0]['department_name']): ?> &middot; <?= e($list[0]['department_name']) ?><?php endif; ?></small></div></div>
              </div>
              <div class="comp-bars">
                <?php foreach ($list as $s): ?>
                  <div class="comp-bar-item"><span><?= e($s['comp_name']) ?></span><div class="progress-bar"><div class="progress-fill" style="width:<?= min(100,(float)$s['score']) ?>%"></div></div><span><?= (float)$s['score'] ?></span></div>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="tab-content" id="tab-catalog">
        <div class="card">
          <div class="card-header">
            <h3>Catálogo de competencias</h3>
            <button class="btn btn-primary btn-small" onclick="compCreate()">+ Agregar competencia</button>
          </div>
          <table class="data-table">
<thead>
              <tr>
                <th>Competencia</th>
                <th>Tipo</th>
                <th>Descripción</th>
                <th>Evaluada por</th>
                <?php if (can('competencias.gestionar')): ?>
                <th>Acciones</th>
                <?php endif; ?>
              </tr>
            </thead>
            <tbody>
              <?php if (!$competencies): ?>
                <tr><td colspan="<?= can('competencias.gestionar') ? 5 : 4 ?>" class="text-muted">No hay competencias definidas.</td></tr>
              <?php endif; ?>
              <?php foreach ($competencies as $c): ?>
                <tr>
                  <td><strong><?= e($c['name']) ?></strong></td>
                  <td><span class="badge badge-<?= $c['type'] === 'tecnica' ? 'warning' : 'info' ?>"><?= ucfirst($c['type']) ?></span></td>
                  <td data-work-text><?= e($c['description'] ?: '—') ?></td>
                  <td><?= pm_role_caption($c['evaluated_by'] ?: '—') ?></td>
                  <?php if (can('competencias.gestionar')): ?>
                  <td>
                    <div class="row-actions">
                      <button type="button" class="btn btn-ghost btn-small" data-edit-comp="1" data-id="<?= (int)$c['id'] ?>" data-name="<?= e($c['name']) ?>" data-type="<?= e($c['type']) ?>" data-desc="<?= e($c['description']) ?>" data-eval="<?= e($c['evaluated_by']) ?>" onclick="compEdit(this)">Editar</button>
                      <form method="post" action="actions/competencies.php" data-competency="<?= e($c['name']) ?>" onsubmit="return confirm(window.pmText('competency.confirm_delete',{name:this.dataset.competency}));"  style="display:inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                        <button type="submit" class="btn btn-danger btn-small">Eliminar</button>
                      </form>
                    </div>
                  </td>
                  <?php endif; ?>
                </tr>
              <?php endforeach; ?>
            </tbody>
</table>
        </div>
      </div>

      <div class="tab-content" id="tab-positions">
        <div class="card">
          <div class="card-header">
            <h3>Competencias por cargo</h3>
            <small class="text-muted">Cada cargo (posición) tiene su propio conjunto de competencias según la metodología de tu empresa. Los empleados muestran las competencias de su cargo.</small>
          </div>
          <?php if (!$positions): ?>
            <p class="text-muted" style="padding:0 24px 24px">Aún no hay cargos definidos. Crea cargos en <a href="positions.php">Cargos</a>.</p>
          <?php else: ?>
          <div class="form-group" style="padding:0 24px;max-width:420px">
            <label>Selecciona un cargo</label>
            <select class="form-select" id="positionSelect">
              <option value="">— Elegir cargo —</option>
              <?php foreach ($positions as $p): ?>
                <?php $positionSource = pm_role_source($p['name']); ?>
                <option value="<?= (int)$p['id'] ?>"<?php if ($positionSource): ?> data-locale-source="<?= e($positionSource) ?>"<?php endif; ?>><?= e($positionSource ? pm_system_label($positionSource) : $p['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div style="padding:0 24px 24px">
            <?php foreach ($positions as $p): ?>
              <?php $assigned = $positionComps[(int)$p['id']] ?? []; ?>
              <div class="position-comp-form" id="poscomp-<?= (int)$p['id'] ?>" style="display:none">
                <form method="post" action="actions/position_competencies.php">
                  <?= csrf_field() ?>
                  <input type="hidden" name="position_id" value="<?= (int)$p['id'] ?>">
                  <input type="hidden" name="position_name" value="<?= e($p['name']) ?>">
                  <p style="font-weight:600;color:#334155">Competencias de <strong><?= pm_role_caption($p['name']) ?></strong></p>
                  <?php if (!$competencies): ?>
                    <p class="text-muted">No hay competencias en el catálogo. Agrégalas primero en la pestaña Catálogo.</p>
                  <?php else: ?>
                    <div class="comp-checklist">
                      <?php foreach ($competencies as $c): ?>
                        <label class="comp-check-item">
                          <input type="checkbox" name="competency_ids[]" value="<?= (int)$c['id'] ?>" <?= in_array((int)$c['id'], $assigned) ? 'checked' : '' ?>>
                          <span><strong><?= e($c['name']) ?></strong><small><?= $c['type'] === 'tecnica' ? 'Técnica' : 'Blanda' ?></small></span>
                        </label>
                      <?php endforeach; ?>
                    </div>
                    <div class="form-actions">
                      <button type="submit" class="btn btn-primary btn-small">Guardar competencias del cargo</button>
                    </div>
                  <?php endif; ?>
                </form>
              </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
        </div>
</div>

<div class="modal-overlay" id="compDefModal">
        <div class="modal">
          <div class="modal-header">
            <h2 id="compModalTitle">Nueva competencia</h2>
            <button class="modal-close" onclick="closeModal('compDefModal')"><i data-lucide="x"></i></button>
          </div>
          <form class="modal-body" method="post" action="actions/competencies.php">
        <?= csrf_field() ?>
            <input type="hidden" name="action" id="compAction" value="create">
            <input type="hidden" name="id" id="compId" value="">
            <div class="form-group">
              <label>Nombre de la competencia</label>
              <input type="text" name="name" id="compName" class="form-input" placeholder="Ej: Pensamiento estratégico" required>
            </div>
            <div class="form-row">
              <div class="form-group">
                <label>Tipo</label>
                <select name="type" id="compType" class="form-select">
                  <option value="blanda">Blanda</option>
                  <option value="tecnica">Técnica</option>
                </select>
              </div>
              <div class="form-group">
                <label>Evaluada por</label>
                <input type="text" name="evaluated_by" id="compEvaluatedBy" class="form-input" placeholder="Ej: Supervisor + Pares">
              </div>
            </div>
            <div class="form-group">
              <label>Descripción</label>
              <textarea name="description" id="compDescription" class="form-input" rows="3" placeholder="Describe esta competencia..."></textarea>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('compDefModal')">Cancelar</button>
              <button type="submit" class="btn btn-primary btn-small">Guardar competencia</button>
            </div>
          </form>
</div>
      </div>
<script>
(function () {
  function initPositionSelector() {
    var sel = document.getElementById('positionSelect');
    if (!sel) return;
    sel.addEventListener('change', function () {
      document.querySelectorAll('.position-comp-form').forEach(function (f) { f.style.display = 'none'; });
      var id = sel.value;
      if (!id) return;
      var form = document.getElementById('poscomp-' + id);
      if (form) form.style.display = 'block';
    });
  }

  function decodeVal(v) {
    var t = document.createElement('textarea');
    t.innerHTML = v || '';
    return t.value;
  }

  function compCreate() {
    document.getElementById('compAction').value = 'create';
    document.getElementById('compId').value = '';
    document.getElementById('compModalTitle').textContent = 'Nueva competencia';
    document.getElementById('compName').value = '';
    document.getElementById('compType').value = 'blanda';
    document.getElementById('compEvaluatedBy').value = '';
    document.getElementById('compDescription').value = '';
    window.openModal && window.openModal('compDefModal');
  }

  function compEdit(btn) {
    document.getElementById('compAction').value = 'update';
    document.getElementById('compId').value = btn.getAttribute('data-id');
    document.getElementById('compModalTitle').textContent = 'Editar competencia';
    document.getElementById('compName').value = decodeVal(btn.getAttribute('data-name'));
    document.getElementById('compType').value = decodeVal(btn.getAttribute('data-type'));
    document.getElementById('compEvaluatedBy').value = decodeVal(btn.getAttribute('data-eval'));
    document.getElementById('compDescription').value = decodeVal(btn.getAttribute('data-desc'));
    window.openModal && window.openModal('compDefModal');
  }

  window.initPositionSelector = initPositionSelector;
  window.compCreate = compCreate;
  window.compEdit = compEdit;
  initPositionSelector();
})();
</script>
<?php require_once __DIR__ . '/partials/footer.php'; ?>

