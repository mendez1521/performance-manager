<?php
/**
 * Objetivos - grid de tarjetas de objetivos.
 * Conectada a la base de datos real.
 */
require_once __DIR__ . '/includes/boot.php';
require_login();
require_once __DIR__ . '/includes/work_progress.php';
require_permission('objetivos.ver');

$user = $GLOBALS['current_user'];
$companyId = current_company_id();
$planningReady = Database::tableExists('performance_goals');
$directSupervisors = direct_supervisor_map($companyId);
$departmentOptionsScope = department_options_sql('id');
$departmentAliasScope = department_options_sql('d.id');
$employeeOptionsScope = employee_scope_sql('e.id');

// Alcance personal: Employee/Manager ven solo sus objetivos
$scope = '';
if (personal_scope()) {
    $scope = ' AND o.responsible_id = ' . my_employee_id();
}
$scope = ' AND ' . resource_scope_sql('objectives','o');

// ---- Filtros (GET) ----
$fTitle = trim($_GET['q'] ?? '');
$fStatus = in_array($_GET['status'] ?? '', ['en_curso', 'en_riesgo', 'completado', 'pendiente'], true) ? $_GET['status'] : '';
$fDept = (int)($_GET['department'] ?? 0);
$fResp = (int)($_GET['responsible'] ?? 0);
$fObjective = (int)($_GET['objective'] ?? 0);
$fDue = ($_GET['due'] ?? '') === 'vencidos';

$filterSql = '';
$filterParams = [];
if ($fTitle !== '') { $filterSql .= ' AND o.title LIKE ?'; $filterParams[] = '%' . $fTitle . '%'; }
if ($fStatus !== '') { $filterSql .= ' AND o.status = ?'; $filterParams[] = $fStatus; }
if ($fDept > 0) { $filterSql .= ' AND o.department_id = ?'; $filterParams[] = $fDept; }
if ($fResp > 0) { $filterSql .= ' AND o.responsible_id = ?'; $filterParams[] = $fResp; }
if ($fObjective > 0) { $filterSql .= ' AND o.id = ?'; $filterParams[] = $fObjective; }
if ($fDue) { $filterSql .= ' AND o.due_date IS NOT NULL AND o.due_date < ? AND o.status <> "completado"'; $filterParams[] = date('Y-m-d'); }

$baseWhere = "o.company_id = $companyId$scope$filterSql";
$filtersParam = $filterParams;

// ---- Objetivos con depto + responsable ----
$objectives = Database::query(
    "SELECT o.id, o.title, o.description, o.progress, o.due_date, o.status, o.responsible_id, o.department_id, o.assignment_id," . ($planningReady ? " o.performance_goal_id, o.success_measure, pg.title AS goal_title, pc.name AS cycle_name, " : " NULL AS performance_goal_id, NULL AS success_measure, NULL AS goal_title, NULL AS cycle_name, ") . "
            d.name AS department_name,
            u.name AS responsible_name, u.avatar AS responsible_avatar,
            (SELECT COUNT(*) FROM tasks t WHERE t.objective_id = o.id) AS total_tasks,
            (SELECT COUNT(*) FROM tasks t WHERE t.objective_id = o.id AND t.status='completada') AS done_tasks,
            (SELECT del.status FROM deliverables del WHERE del.objective_id = o.id AND del.employee_id = o.responsible_id ORDER BY del.id DESC LIMIT 1) AS delivery_status
     FROM objectives o
     " . ($planningReady ? "LEFT JOIN performance_goals pg ON pg.id=o.performance_goal_id AND pg.company_id=o.company_id LEFT JOIN performance_cycles pc ON pc.id=pg.cycle_id AND pc.company_id=o.company_id" : "") . "
     LEFT JOIN departments d ON d.id = o.department_id AND d.company_id = o.company_id
     LEFT JOIN employees emp ON emp.id = o.responsible_id AND emp.company_id = o.company_id
     LEFT JOIN users u ON u.id = emp.user_id
     WHERE $baseWhere
     ORDER BY (o.status <> 'completado') DESC,
              FIELD(o.status,'en_riesgo','en_curso','pendiente','completado') ASC,
              CASE WHEN o.due_date IS NOT NULL AND o.due_date < ? AND o.status <> 'completado' THEN 0 ELSE 1 END ASC,
              o.due_date IS NULL ASC, o.due_date ASC, o.id DESC",
    array_merge($filtersParam, [date('Y-m-d')])
);

// ---- Selects del modal ----
$departments = Database::query("SELECT id, name FROM departments WHERE company_id = $companyId AND $departmentOptionsScope ORDER BY name");
$employees = Database::query(
    "SELECT e.id, u.name FROM employees e JOIN users u ON u.id=e.user_id WHERE e.company_id = $companyId AND $employeeOptionsScope ORDER BY u.name"
);
$planningGoals = $planningReady ? Database::query("SELECT g.id,g.title,g.department_id,c.name AS cycle_name,d.name AS department_name FROM performance_goals g JOIN performance_cycles c ON c.id=g.cycle_id AND c.company_id=g.company_id LEFT JOIN departments d ON d.id=g.department_id WHERE g.company_id=? AND c.status<>'cerrado' ORDER BY c.starts_on DESC,g.department_id IS NOT NULL,d.name,g.title", [$companyId]) : [];

$avatarColors = ['#dbeafe','#fce7f3','#dcfce7','#f5f3ff','#fef3c7'];

$statusMap = [
    'en_curso'   => 'En curso',
    'en_riesgo'  => 'En riesgo',
    'completado' => 'Completado',
    'pendiente'  => 'Pendiente',
];

$myEmpId = my_employee_id();

$active_page = 'objectives';
$page_title = 'Objetivos';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="page-header">
        <div>
          <h1>Objetivos</h1>
          <p class="page-subtitle">Define metas claras y mide el avance del equipo</p>
          <?php if ($planningReady): ?><a href="performance-plan.php" class="btn btn-ghost btn-small">Ver plan de desempeño</a><?php endif; ?>
        </div>
<div class="page-actions">
          <?php if (can('objetivos.crear')): ?>
            <button class="btn btn-primary btn-small" onclick="openModal('objectiveModal')"><i data-lucide="plus"></i> Nuevo objetivo</button>
          <?php endif; ?>
        </div>
</div>

      <form data-live-filter method="get" action="objectives.php" class="objectives-filters">
        <div class="control">
          <label>Buscar</label>
          <input type="text" name="q" class="form-input" placeholder="Título..." value="<?= e($fTitle) ?>">
        </div>
        <div class="control">
          <label>Estado</label>
          <select name="status" class="form-select">
            <option value="">Todos</option>
            <?php foreach ($statusMap as $sv => $sl): ?>
              <option value="<?= $sv ?>" <?= $fStatus === $sv ? 'selected' : '' ?>><?= $sl ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="control">
          <label>Departamento</label>
          <select name="department" class="form-select">
            <option value="">Todos</option>
            <?php foreach ($departments as $d): ?>
              <option<?= pm_department_attrs($d['name'] ?? null) ?> value="<?= (int)$d['id'] ?>" <?= $fDept === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="control">
          <label>Responsable</label>
          <select name="responsible" class="form-select">
            <option value="">Todos</option>
            <?php foreach ($employees as $emp): ?>
              <option value="<?= (int)$emp['id'] ?>" <?= $fResp === (int)$emp['id'] ? 'selected' : '' ?>><?= e($emp['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="control">
          <label>Fecha</label>
          <select name="due" class="form-select">
            <option value="">Todas</option>
            <option value="vencidos" <?= $fDue ? 'selected' : '' ?>>Vencidos</option>
          </select>
        </div>
        <div class="actions">
          <button type="submit" class="btn btn-primary btn-small"><i data-lucide="filter"></i> Filtrar</button>
          <a href="objectives.php" class="btn btn-ghost btn-small" style="text-decoration:none">Limpiar</a>
        </div>
      </form>

      <?php if ($f = flash('success')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#dcfce7;color:#16a34a;border-radius:10px;padding:12px;display:block"><?= e($f) ?></div>
      <?php endif; ?>
      <?php if ($err = flash('error')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#fee2e2;color:#dc2626;border-radius:10px;padding:12px;display:block"><?= e($err) ?></div>
      <?php endif; ?>

<div class="objectives-grid">
        <?php foreach ($objectives as $i => $o):
            $isOverdue = $o['status'] !== 'completado' && $o['due_date'] && $o['due_date'] < date('Y-m-d');
            $isRisk = $o['status'] === 'en_riesgo';
            $cardCls = ($isOverdue ? ' objective-overdue' : '') . ($isRisk ? ' objective-risk' : '');
        ?>
          <div class="objective-card<?= $cardCls ?>">
            <div class="objective-header">
              <span<?= pm_department_attrs($o['department_name'] ?? null) ?> class="objective-dept"><?= e($o['department_name'] ?: '—') ?></span>
              <?= badge($o['status']) ?>
            </div>
            <h3><a href="#" class="objective-detail-link" onclick="event.preventDefault(); showObjectiveDetail(<?= (int)$o['id'] ?>);" data-work-text><?= e($o['title']) ?></a></h3>
            <?php if ($o['goal_title']): ?><p class="objective-plan-link"><strong><?= e($o['cycle_name']) ?></strong> · <?= e($o['goal_title']) ?></p><?php endif; ?>
            <?php if ($o['description']): ?><p data-work-text><?= e($o['description']) ?></p><?php endif; ?>
            <div class="objective-meta">
              <div class="cell-user"><?= person_avatar_html($o['responsible_name'] ?: '—', $o['responsible_avatar'] ?? '', 'avatar avatar-xs') ?> <?= e($o['responsible_name'] ?: 'Sin responsable') ?></div>
              <span><?= fecha($o['due_date']) ?></span>
            </div>
            <?php work_progress_field('objective', $o, $o['responsible_id'], 'objectives.php'); ?>
            <div class="objective-footer">
              <span class="obj-tasks"><?= $o['done_tasks'] ?>/<?= $o['total_tasks'] ?> tareas</span>
            </div>
            <?php $isMine = $myEmpId > 0 && (int)$o['responsible_id'] === $myEmpId; ?>
            <?php if ($isMine && can('entregables.ver')): ?>
              <div class="objective-deliver" style="margin-top:10px;padding-top:10px;border-top:1px solid #f1f5f9;display:flex;align-items:center;justify-content:space-between">
                <?php if ($o['delivery_status'] === 'entregado'): ?>
                  <span class="badge badge-info">Entrega en revisión</span>
                <?php elseif ($o['delivery_status'] === 'aprobado' || $o['delivery_status'] === 'completada'): ?>
                  <span class="badge badge-success">Entrega aprobada</span>
                <?php elseif ($o['status'] !== 'completado'): ?>
                  <button type="button" class="btn btn-ghost btn-small" onclick="openModal('objUploadModal'); document.getElementById('objUploadObjId').value=<?= (int)$o['id'] ?>">
                    <i data-lucide="upload"></i>
                    <?= $o['delivery_status'] === 'rechazado' ? 'Volver a entregar' : ($o['delivery_status'] === 'pendiente' ? 'Subir entrega' : 'Entregar objetivo') ?>
                  </button>
                <?php endif; ?>
              </div>
            <?php endif; ?>

            <?php $canMove = can('objetivos.editar'); $canDel = can('objetivos.eliminar'); ?>
            <?php if ($canMove || $canDel): ?>
              <div class="objective-actions">
                <?php if ($canMove): ?>
                  <select class="form-select" style="font-size:12px;padding:6px 8px" onchange="moveObjective(<?= (int)$o['id'] ?>, this.value)">
                    <option value="">Estado…</option>
                    <?php foreach ($statusMap as $sv => $sl): ?>
                      <?php if ($sv !== $o['status']): ?><option value="<?= $sv ?>"><?= $sl ?></option><?php endif; ?>
                    <?php endforeach; ?>
                  </select>
                  <button type="button" class="btn btn-ghost btn-small" title="Editar" onclick="openEditObjective(<?= (int)$o['id'] ?>)"><i data-lucide="pencil"></i></button>
                <?php endif; ?>
                <?php if ($canDel): ?>
                  <button type="button" class="btn btn-ghost btn-small" title="Eliminar" onclick="deleteObjective(<?= (int)$o['id'] ?>)"><i data-lucide="trash-2"></i></button>
                <?php endif; ?>
              </div>
            <?php endif; ?>
            <?php if ($isMine || can('objetivos.editar')): ?>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        <?php if (can('objetivos.crear')): ?>
        <div class="objective-card objective-card-new" onclick="openModal('objectiveModal')">
          <div class="objective-new-icon"><i data-lucide="plus"></i></div>
          <p>Crear nuevo objetivo</p>
        </div>
        <?php endif; ?>
      </div>

      <div class="modal-overlay" id="objectiveModal">
        <div class="modal work-assignment-modal">
          <div class="modal-header">
            <h2>Nuevo objetivo</h2>
            <button class="modal-close" onclick="closeModal('objectiveModal')"><i data-lucide="x"></i></button>
          </div>
          <form class="modal-body work-assignment-form" method="post" action="actions/objectives.php">
        <?= csrf_field() ?>
<p class="work-form-intro">Define el resultado esperado y el plazo. Cada miembro seleccionado podrá registrar su propio avance.</p>
<div class="work-form-context"><?php assignment_recipient_field(); ?></div>
            <div class="form-group">
              <label>Título del objetivo</label>
              <input type="text" name="title" class="form-input" placeholder="Ej: Incrementar ventas Q2" required>
            </div>
            <div class="form-group">
              <label>Descripción</label>
              <textarea name="description" class="form-input" rows="3" placeholder="Describe el objetivo..."></textarea>
            </div>
            <?php if ($planningReady): ?><div class="form-group"><label>Meta superior del plan (opcional)</label><select name="performance_goal_id" class="form-select"><option value="0">Sin vincular todavía</option><?php foreach ($planningGoals as $g): ?><option<?= pm_department_attrs($g['department_name'] ?? null) ?> value="<?= (int)$g['id'] ?>"><?= e($g['cycle_name'].' · '.($g['department_name'] ?: 'Empresa').' · '.$g['title']) ?></option><?php endforeach; ?></select></div><div class="form-group"><label>¿Cómo se medirá el resultado?</label><textarea name="success_measure" class="form-input" rows="2" placeholder="Indicador, meta y fuente de datos"></textarea></div><?php endif; ?>
            <div class="form-row">
              <div class="form-group">
                <label>Fecha límite</label>
                <input type="date" name="due_date" class="form-input">
              </div>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('objectiveModal')">Cancelar</button>
              <button type="submit" class="btn btn-primary btn-small">Crear objetivo</button>
            </div>
          </form>
        </div>
</div>

      <!-- Modal subir entrega desde un objetivo asignado -->
      <div class="modal-overlay" id="objUploadModal">
        <div class="modal">
          <div class="modal-header">
            <h2>Entregar objetivo</h2>
            <button class="modal-close" onclick="closeModal('objUploadModal')"><i data-lucide="x"></i></button>
          </div>
          <form class="modal-body" method="post" action="actions/deliverables.php" enctype="multipart/form-data">
            <?= csrf_field() ?>
<input type="hidden" name="action" value="submit_objective">
            <input type="hidden" name="objective_id" id="objUploadObjId" value="">
            <p class="text-muted" style="margin-top:0">Sube el archivo que evidencia el avance o cumplimiento de este objetivo.</p>
            <div class="form-group">
              <label>Archivo (PDF, Word, Excel, imagen o ZIP)</label>
              <input type="file" name="archive" class="form-input" required
                     accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.png,.jpg,.jpeg,.gif,.webp,.zip">
              <small class="text-muted">Tamaño máximo: 20 MB.</small>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('objUploadModal')">Cancelar</button>
              <button type="submit" class="btn btn-primary btn-small"><i data-lucide="upload"></i> Enviar entrega</button>
            </div>
          </form>
        </div>
      </div>

      <!-- Modal detalle de objetivo -->
      <div class="modal-overlay" id="objectiveDetailModal">
        <div class="modal">
          <div class="modal-header">
            <h2>Objetivo</h2>
            <button class="modal-close" onclick="closeModal('objectiveDetailModal')"><i data-lucide="x"></i></button>
          </div>
          <div class="modal-body" id="objectiveDetailBody"></div>
        </div>
      </div>

      <!-- Modal editar objetivo -->
      <div class="modal-overlay" id="objectiveEditModal">
        <div class="modal work-assignment-modal">
          <div class="modal-header">
            <h2>Editar objetivo</h2>
            <button class="modal-close" onclick="closeModal('objectiveEditModal')"><i data-lucide="x"></i></button>
          </div>
          <form class="modal-body work-assignment-form" method="post" action="actions/objectives.php">
            <?= csrf_field() ?>
<p class="work-form-intro">Define el resultado esperado, el responsable y el plazo. Los campos se guardan juntos al confirmar.</p>
<div class="work-form-context"><?php assignment_select_field(); ?><small>Elige la persona y su área. Si cambias la selección, el objetivo se reasignará a esa persona.</small></div>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="objective_id" id="objEditId" value="">
            <input type="hidden" name="responsible_id" id="objEditResponsible" value="">
            <div class="form-group">
              <label>Título</label>
              <input type="text" name="title" id="objEditTitle" class="form-input" required>
            </div>
            <div class="form-group">
              <label>Descripción</label>
              <textarea name="description" id="objEditDesc" class="form-input" rows="3"></textarea>
            </div>
            <?php if ($planningReady): ?><div class="form-group"><label>Meta superior del plan (opcional)</label><select name="performance_goal_id" id="objEditGoal" class="form-select"><option value="0">Sin vincular todavía</option><?php foreach ($planningGoals as $g): ?><option<?= pm_department_attrs($g['department_name'] ?? null) ?> value="<?= (int)$g['id'] ?>"><?= e($g['cycle_name'].' · '.($g['department_name'] ?: 'Empresa').' · '.$g['title']) ?></option><?php endforeach; ?></select></div><div class="form-group"><label>¿Cómo se medirá el resultado?</label><textarea name="success_measure" id="objEditMeasure" class="form-input" rows="2"></textarea></div><?php endif; ?>
            <div class="form-row">
              <div class="form-group">
                <label>Fecha límite</label>
                <input type="date" name="due_date" id="objEditDue" class="form-input">
              </div>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('objectiveEditModal')">Cancelar</button>
              <button type="submit" class="btn btn-primary btn-small">Guardar</button>
            </div>
          </form>
        </div>
      </div>

      <!-- Modal progreso -->
      <div class="modal-overlay" id="objectiveProgressModal">
        <div class="modal">
          <div class="modal-header">
            <h2>Actualizar progreso</h2>
            <button class="modal-close" onclick="closeModal('objectiveProgressModal')"><i data-lucide="x"></i></button>
          </div>
          <form class="modal-body" method="post" action="actions/objectives.php">
            <?= csrf_field() ?>
<input type="hidden" name="action" value="set_progress">
            <input type="hidden" name="objective_id" id="objProgId" value="">
            <div class="form-group">
              <label>Progreso (%)</label>
              <input type="number" name="progress" id="objProgValue" class="form-input" min="0" max="100" step="1" required>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('objectiveProgressModal')">Cancelar</button>
              <button type="submit" class="btn btn-primary btn-small">Guardar</button>
            </div>
          </form>
        </div>
      </div>

      <script>
        window.__OBJECTIVES__ = <?= json_encode($objectives, JSON_UNESCAPED_UNICODE) ?>;
        window.objectiveById = function (id) { return window.__OBJECTIVES__.find(function (o) { return String(o.id) === String(id); }); };

        function objectiveFields(o) {
          return {
            id: o.id,
            responsible_id: o.responsible_id || 0,
            assignment_id: o.assignment_id || 0,
            title: o.title,
            description: o.description || '',
            due_date: o.due_date || '',
            status: o.status,
            progress: Number(o.progress) || 0,
            responsible_name: o.responsible_name || 'Sin responsable',
            department_name: o.department_name || '—',
            done_tasks: o.done_tasks || 0,
            total_tasks: o.total_tasks || 0,
            performance_goal_id: o.performance_goal_id || 0,
            success_measure: o.success_measure || '',
            goal_title: o.goal_title || '',
            cycle_name: o.cycle_name || '',
          };
        }

        function showObjectiveDetail(id) {
          var o = objectiveFields(window.objectiveById(id));
          var labels = { en_curso: 'En curso', en_riesgo: 'En riesgo', completado: 'Completado', pendiente: 'Pendiente' };
          var since = ['En curso', 'En riesgo', 'Pendiente'].indexOf(labels[o.status]) !== -1 ? '' : 'entregado';
          var body = document.getElementById('objectiveDetailBody');
          body.innerHTML =
            '<p class="text-muted" style="margin-top:0">' + o.department_name + '</p>' +
            '<h3 data-work-text style="margin-top:0">' + escapeHtml(o.title) + '</h3>' +
            (o.description ? '<p data-work-text>' + escapeHtml(o.description) + '</p>' : '') +
            (o.goal_title ? '<p><strong>Plan:</strong> ' + escapeHtml(o.cycle_name) + ' · ' + escapeHtml(o.goal_title) + '</p>' : '') +
            (o.success_measure ? '<p><strong>Medida de éxito:</strong> ' + escapeHtml(o.success_measure) + '</p>' : '') +
            '<div class="form-row" style="display:flex;flex-wrap:wrap;gap:16px;margin:12px 0">' +
              '<div><div class="text-muted" style="font-size:12px">Responsable</div><strong>' + escapeHtml(o.responsible_name) + '</strong></div>' +
              '<div><div class="text-muted" style="font-size:12px">Estado</div><strong>' + labels[o.status] + '</strong></div>' +
              '<div><div class="text-muted" style="font-size:12px">Fecha límite</div><strong>' + (o.due_date ? escapeHtml(o.due_date) : '—') + '</strong></div>' +
              '<div><div class="text-muted" style="font-size:12px">Tareas</div><strong>' + o.done_tasks + '/' + o.total_tasks + '</strong></div>' +
            '</div>' +
            '<div class="progress-bar"><div class="progress-fill' + (o.status === 'en_riesgo' ? ' warning' : '') + '" style="width:' + o.progress + '%"></div></div>' +
            '<p class="progress-text">' + o.progress + '% completado</p>';
          openModal('objectiveDetailModal');
        }

        function openEditObjective(id) {
          var o = objectiveFields(window.objectiveById(id));
          document.getElementById('objEditId').value = o.id;
          document.getElementById('objEditResponsible').value = o.responsible_id;
          document.querySelector('#objectiveEditModal select[name="assignment_id"]').value = o.assignment_id || '0';
          document.getElementById('objEditTitle').value = o.title;
          document.getElementById('objEditDesc').value = o.description;
          if (document.getElementById('objEditGoal')) document.getElementById('objEditGoal').value = o.performance_goal_id;
          if (document.getElementById('objEditMeasure')) document.getElementById('objEditMeasure').value = o.success_measure;
          document.getElementById('objEditDue').value = o.due_date;
          window.pmLocalizeEditor?.('objective');
          openModal('objectiveEditModal');
        }

        document.querySelector('#objectiveEditModal select[name="assignment_id"]').addEventListener('change', function () {
          const employeeId = this.selectedOptions[0]?.dataset.employeeId;
          if (employeeId) document.getElementById('objEditResponsible').value = employeeId;
        });

        function openProgress(id, cur) {
          document.getElementById('objProgId').value = id;
          document.getElementById('objProgValue').value = cur;
          openModal('objectiveProgressModal');
        }

        function moveObjective(id, status) {
          if (!status) return;
          const keys = {en_curso:'ui.in_progress_2', en_riesgo:'ui.at_risk', completado:'ui.completed_3', pendiente:'ui.pending'};
          if (!keys[status] || !confirm(window.pmText('objective.confirm_status', {status:window.pmText(keys[status])}))) return;
          submitForm('actions/objectives.php', { action: 'set_status', objective_id: id, status: status });
        }

        function deleteObjective(id) {
          if (!confirm('¿Eliminar este objetivo? Esta acción no se puede deshacer.')) return;
          submitForm('actions/objectives.php', { action: 'delete', objective_id: id });
        }

        function submitForm(url, data) {
          var f = document.createElement('form');
          f.method = 'POST';
          f.action = url;
          f.style.display = 'none';
          data['csrf_token'] = window.CSRF_TOKEN;
          Object.keys(data).forEach(function (k) {
            var i = document.createElement('input');
            i.type = 'hidden';
            i.name = k;
            i.value = data[k];
            f.appendChild(i);
          });
          document.body.appendChild(f);
          f.submit();
        }

        function escapeHtml(s) {
          return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
          });
        }

        // Exponer funciones/estado al ámbito global para los onclick inline,
        // que se evalúan en window (el script de esta página se inyecta vía SPA).
        window.objectiveById = window.__OBJECTIVES__ ? function (id) { return window.__OBJECTIVES__.find(function (o) { return String(o.id) === String(id); }); } : null;
        window.objectiveFields = objectiveFields;
        window.showObjectiveDetail = showObjectiveDetail;
        window.openEditObjective = openEditObjective;
        window.openProgress = openProgress;
        window.moveObjective = moveObjective;
        window.deleteObjective = deleteObjective;
        window.submitForm = submitForm;
        window.escapeHtml = escapeHtml;
      </script>
<?php require_once __DIR__ . '/partials/footer.php'; ?>

