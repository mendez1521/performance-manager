<?php
/**
 * Evaluaciones - ciclo de evaluaciones de desempeño.
 * Conectada a la base de datos real.
 */
require_once __DIR__ . '/includes/boot.php';
require_login();
require_permission('evaluaciones.ver');

$user = $GLOBALS['current_user'];
$companyId = current_company_id();
$directSupervisors = direct_supervisor_map($companyId);
$departmentOptionsScope = department_options_sql('id');
$departmentAliasScope = department_options_sql('d.id');
$employeeOptionsScope = employee_scope_sql('e.id');

// El revisor superior ve también las evaluaciones que le fueron remitidas.
$ownScope=resource_scope_sql('evaluations','ev');
$reviewScope=Database::tableExists('evaluation_finalizations')
    ? 'EXISTS (SELECT 1 FROM evaluation_finalizations rf WHERE rf.evaluation_id=ev.id AND rf.company_id=ev.company_id AND rf.reviewer_user_id='.(int)current_user()['id'].')'
    : '0=1';
$scope=personal_scope()
    ? ' AND ((ev.employee_id='.(int)my_employee_id().' AND '.$ownScope.') OR '.$reviewScope.')'
    : ' AND ('.$ownScope.' OR '.$reviewScope.')';
$ackAvailable = Database::tableExists('evaluation_acknowledgements');
$versionsAvailable = Database::tableExists('evaluation_versions');
$cycleReviewAvailable = Database::tableExists('evaluation_cycle_reviews') && Database::tableExists('evaluation_behavior_reviews');
$planAgreementAvailable=Database::tableExists('performance_plan_agreements');
$cycles = $cycleReviewAvailable ? Database::query('SELECT id,name,status FROM performance_cycles WHERE company_id=? ORDER BY starts_on DESC,id DESC',[$companyId]) : [];
if (!empty($_GET['employee_id'])) require_scope((int)$_GET['employee_id'] === my_employee_id() || can_manage_employee((int)$_GET['employee_id']));

// ---- Stats ----
$stats = [
    'completadas' => (int)Database::value("SELECT COUNT(*) FROM evaluations ev WHERE ev.company_id = $companyId$scope AND ev.status='completada'"),
    'pendientes'  => (int)Database::value("SELECT COUNT(*) FROM evaluations ev WHERE ev.company_id = $companyId$scope AND ev.status IN ('pendiente','programada','en_progreso')"),
    'promedio'    => Database::value("SELECT ROUND(AVG(ev.score),1) FROM evaluations ev WHERE ev.company_id = $companyId$scope AND ev.status='completada' AND ev.score IS NOT NULL"),
    'mayor'       => Database::value("SELECT MAX(ev.score) FROM evaluations ev WHERE ev.company_id = $companyId$scope AND ev.status='completada' AND ev.score IS NOT NULL"),
];
$stats['promedio'] = $stats['promedio'] ?: 0;
$stats['mayor'] = $stats['mayor'] ?: 0;

// ---- Tipos de evaluación ----
$types = Database::query("SELECT * FROM evaluation_types");

// ---- Selects de empleados y evaluadores ----
$employees = Database::query(
    "SELECT e.id, e.department_id, u.name FROM employees e JOIN users u ON u.id=e.user_id WHERE e.company_id = $companyId AND $employeeOptionsScope ORDER BY u.name"
);

// ---- Departamentos y evaluador automático (jefe de departamento o RRHH) ----
$departments = Database::query(
    "SELECT d.id, d.name, d.manager_id, mu.name AS manager_name
     FROM departments d
     LEFT JOIN employees me ON me.id = d.manager_id
     LEFT JOIN users mu ON mu.id = me.user_id
     WHERE d.company_id = $companyId AND $departmentAliasScope
     ORDER BY d.name"
);

$deptEvaluatorMap = [];
foreach ($departments as $dept) {
    $deptEvaluatorMap[(int)$dept['id']] = evaluation_default_evaluator_for_dept($companyId, (int)$dept['id']);
}
$empEvaluatorMap = [];
foreach ($employees as $emp) {
    $empEvaluatorMap[(int)$emp['id']] = evaluation_default_evaluator($companyId, (int)$emp['id']);
}

// ---- Filtros (GET) ----
$fQ       = trim($_GET['q'] ?? '');
$fStatus  = in_array($_GET['status'] ?? '', ['pendiente', 'programada', 'en_progreso', 'completada'], true) ? $_GET['status'] : '';
$fEmp     = (int)($_GET['employee'] ?? 0);
$fType    = (int)($_GET['type'] ?? 0);

$filterSql = '';
$filterParams = [];
if ($fQ !== '') { $filterSql .= ' AND u.name LIKE ?'; $filterParams[] = '%' . $fQ . '%'; }
if ($fStatus !== '') { $filterSql .= ' AND ev.status = ?'; $filterParams[] = $fStatus; }
if ($fEmp > 0) { $filterSql .= ' AND ev.employee_id = ?'; $filterParams[] = $fEmp; }
if ($fType > 0) { $filterSql .= ' AND ev.type_id = ?'; $filterParams[] = $fType; }

$baseWhere = "ev.company_id = $companyId$scope$filterSql";

$ackSelect = $ackAvailable ? 'ack.acknowledged_at' : 'NULL AS acknowledged_at';
$ackJoin = $ackAvailable ? 'LEFT JOIN evaluation_acknowledgements ack ON ack.evaluation_id = ev.id AND ack.company_id = ev.company_id' : '';
$evaluations = Database::query(
    "SELECT ev.id, ev.period, ev.score, ev.auto_score, ev.evaluator_score, ev.status, ev.employee_id, ev.primary_assignment_id, ev.type_id, ev.evaluator_id, $ackSelect," . ($cycleReviewAvailable ? " ev.cycle_id, pc.name AS cycle_name, EXISTS(SELECT 1 FROM evaluation_cycle_reviews cr WHERE cr.evaluation_id=ev.id AND cr.company_id=ev.company_id) AS has_cycle_review, " : " NULL AS cycle_id, NULL AS cycle_name, 0 AS has_cycle_review, ") . "
            u.name AS employee_name, u.avatar AS employee_avatar, d.name AS department_name,
            et.name AS type_name,
            eu.name AS evaluator_name
     FROM evaluations ev
     " . ($cycleReviewAvailable ? "LEFT JOIN performance_cycles pc ON pc.id=ev.cycle_id AND pc.company_id=ev.company_id" : "") . "
     $ackJoin
     JOIN employees emp ON emp.id = ev.employee_id AND emp.company_id = ev.company_id
     JOIN users u ON u.id = emp.user_id
     LEFT JOIN departments d ON d.id = emp.department_id
     LEFT JOIN evaluation_types et ON et.id = ev.type_id
     LEFT JOIN employees evemp ON evemp.id = ev.evaluator_id
     LEFT JOIN users eu ON eu.id = evemp.user_id
     WHERE $baseWhere
     ORDER BY FIELD(ev.status,'en_progreso','programada','pendiente','completada') ASC, ev.id DESC",
    $filterParams
);
$versionMap = [];
$visibleEvaluationIds = array_map(fn($ev) => (int)$ev['id'], $evaluations);
$finalizationMap=[];
if (Database::tableExists('evaluation_finalizations') && $visibleEvaluationIds) {
    $marks=implode(',',array_fill(0,count($visibleEvaluationIds),'?'));
    foreach(Database::query('SELECT evaluation_id,status FROM evaluation_finalizations WHERE company_id=? AND evaluation_id IN ('.$marks.')',array_merge([$companyId],$visibleEvaluationIds)) as $flowRow) $finalizationMap[(int)$flowRow['evaluation_id']]=$flowRow['status'];
}
if ($versionsAvailable && $visibleEvaluationIds) {
    $marks = implode(',', array_fill(0, count($visibleEvaluationIds), '?'));
    $versionRows = Database::query('SELECT evaluation_id, snapshot_json, change_reason, changed_at FROM evaluation_versions WHERE company_id = ? AND evaluation_id IN (' . $marks . ') ORDER BY id DESC', array_merge([$companyId], $visibleEvaluationIds));
    foreach ($versionRows as $versionRow) $versionMap[(int)$versionRow['evaluation_id']][] = $versionRow;
}

$evalStatusKeys = [
    'pendiente'=>'ui.pending', 'programada'=>'frontier.T045',
    'en_progreso'=>'ui.in_progress', 'completada'=>'ui.completed',
];
$evalReasonKeys = [
    'creacion'=>'evaluation.created', 'estado_anterior'=>'evaluation.previous',
    'edicion'=>'evaluation.edited', 'estado'=>'ui.status_changed', 'calificacion'=>'evaluation.graded',
];
$statusMapEval = array_map(static fn($key) => pm_text($key, [], 'es'), $evalStatusKeys);
$evalLabel = static function (string $key, array $params = []): string {
    $attrs = '';
    foreach ($params as $name => $value) $attrs .= ' data-' . $name . '="' . e($value) . '"';
    return '<span data-pm-key="' . e($key) . '"' . $attrs . '>' . e(pm_text($key, $params)) . '</span>';
};
$evalDate = static function ($date): string {
    return '<time data-localized-short-date="' . e($date) . '">' . e(localized_short_date($date)) . '</time> ' . e(fecha($date, 'H:i'));
};

// ---- Puntaje (metodología de la empresa) por empleado ----
$scoringEnabled = (int)(scoring_config($companyId)['enabled'] ?? 1);
$scoreMap = [];
$scoreCache = [];
$assignmentWeight = 60.0;
// The saved grade uses the assignment share even when its table column is hidden.
if ($evaluations) {
    $assignmentWeight = max(0, min(100, (float)(scoring_config($companyId)['weight_assignments'] ?? 60.0)));
    foreach ($evaluations as $ev) {
        $eid = (int)$ev['employee_id'];
        try {
            $cycleForScore=!empty($ev['cycle_id']) ? (int)$ev['cycle_id'] : null;
            $assignmentForScore=$cycleForScore ? (int)($ev['primary_assignment_id'] ?? 0) : null;
            $scoreKey=$eid.':'.($cycleForScore??0).':'.($assignmentForScore??0);
            if(!isset($scoreCache[$scoreKey])) $scoreCache[$scoreKey]=evaluation_assignment_share($companyId,$eid,$cycleForScore,$assignmentForScore);
            $s=$scoreCache[$scoreKey];
            $scoreMap[(int)$ev['id']] = [
                'total'      => round((float)$s['total'], 1),
                'max'        => (int)$s['max'],
                'auto'       => (float)$s['auto'],
                'weight'     => $assignmentWeight,
                'cycle'      => !empty($ev['cycle_id']),
                'items'      => [
                    'tasks'        => ['total' => (int)$s['items']['tasks']['total'], 'done' => $s['items']['tasks']['done']],
                    'objectives'   => ['total' => (int)$s['items']['objectives']['total'], 'done' => $s['items']['objectives']['done']],
                    'deliverables' => ['total' => (int)$s['items']['deliverables']['total'], 'done' => (int)$s['items']['deliverables']['done']],
                ],
            ];
        } catch (Throwable $ignored) { $scoreMap[(int)$ev['id']]=null; }
    }
}

$active_page = 'evaluations';
$page_title = 'Evaluaciones';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="page-header">
        <div>
          <h1>Evaluaciones</h1>
          <p class="page-subtitle">Ciclos de evaluación de desempeño del equipo</p>
        </div>
<div class="page-actions">
          <?php if (can('evaluaciones.crear')): ?>
            <button class="btn btn-primary btn-small" onclick="evalNewOpen()">+ Nueva evaluación</button>
          <?php endif; ?>
        </div>
      </div>

<?php if ($f = flash('success')): ?>
        <div class="jp-note jp-note-success"><i data-lucide="check-circle-2"></i><span><?= e($f) ?></span></div>
      <?php endif; ?>
      <?php if ($err = flash('error')): ?>
        <div class="jp-note jp-note-error"><i data-lucide="alert-triangle"></i><span><?= e($err) ?></span></div>
      <?php endif; ?>
      <?php if (!$ackAvailable || !$versionsAvailable): ?>
        <div class="jp-note jp-note-error"><i data-lucide="alert-triangle"></i><span>La actualización de evaluaciones en la base de datos está pendiente. El historial y la constancia de lectura estarán disponibles después de completarla.</span></div>
      <?php endif; ?>

      <form data-live-filter method="get" action="evaluations.php" class="objectives-filters">
        <div class="control">
          <label>Buscar</label>
          <input type="text" name="q" class="form-input" placeholder="Empleado..." value="<?= e($fQ) ?>">
        </div>
        <div class="control">
          <label>Estado</label>
          <select name="status" class="form-select">
            <option value="">Todos</option>
            <?php foreach ($statusMapEval as $sv => $sl): ?>
              <option value="<?= $sv ?>" <?= $fStatus === $sv ? 'selected' : '' ?>><?= $sl ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="control">
          <label>Empleado</label>
          <select name="employee" class="form-select">
            <option value="">Todos</option>
            <?php foreach ($employees as $emp): ?>
              <option value="<?= (int)$emp['id'] ?>" <?= $fEmp === (int)$emp['id'] ? 'selected' : '' ?>><?= e($emp['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="control">
          <label>Tipo</label>
          <select name="type" class="form-select">
            <option value="">Todos</option>
            <?php foreach ($types as $t): ?>
              <option value="<?= (int)$t['id'] ?>" <?= $fType === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="actions">
          <button type="submit" class="btn btn-primary btn-small"><i data-lucide="filter"></i> Filtrar</button>
          <a href="evaluations.php" class="btn btn-ghost btn-small" style="text-decoration:none">Limpiar</a>
        </div>
      </form>

      <div class="stats-cards stats-cards-sm">
        <div class="stat-card">
          <div class="stat-icon green"><i data-lucide="check"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $stats['completadas'] ?></span>
            <span class="stat-label">Completadas</span>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon orange"><i data-lucide="clock"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $stats['pendientes'] ?></span>
            <span class="stat-label">Pendientes</span>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon blue"><i data-lucide="bar-chart-3"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= number_format((float)$stats['promedio'],1) ?></span>
            <span class="stat-label">Promedio general</span>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon purple"><i data-lucide="star"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= number_format((float)$stats['mayor'],0) ?></span>
            <span class="stat-label">Mayor calificación</span>
          </div>
        </div>
      </div>

<div class="card">
        <div class="card-header">
          <h3>Evaluaciones recientes</h3>
        </div>
        <div class="table-responsive recent-evaluations">
        <table class="data-table">
          <thead>
            <tr>
              <th>Empleado</th>
              <th>Tipo de evaluación</th>
              <th>Período</th>
              <th>Calificación</th>
              <?php if ($scoringEnabled): ?><th title="Cumplimiento de las asignaciones medido por el sistema">Asignaciones</th><?php endif; ?>
              <th>Estado</th>
              <th>Evaluador</th>
              <th>Acciones</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$evaluations): ?>
              <tr><td colspan="<?= $scoringEnabled ? 8 : 7 ?>" class="text-muted">No hay evaluaciones registradas.</td></tr>
            <?php endif; ?>
            <?php foreach ($evaluations as $ev): ?>
              <?php $canEdit = can('evaluaciones.editar') && (company_wide_scope() || (!empty($ev['primary_assignment_id']) && can_evaluate_assignment((int)$ev['primary_assignment_id']))); $canDel = can('evaluaciones.eliminar') && $canEdit; ?>
              <?php $scE = $scoreMap[(int)$ev['id']] ?? null; ?>
              <?php $proposedForMe=(int)$ev['employee_id']===my_employee_id() && isset($finalizationMap[(int)$ev['id']]) && !in_array($finalizationMap[(int)$ev['id']],['meeting_recorded','employee_responded','closed'],true); ?>
              <tr>
                <td class="eval-cell"><div class="eval-caption"><?= $evalLabel('ui.employee_2') ?></div><div class="cell-user"><?= person_avatar_html($ev['employee_name'], $ev['employee_avatar'] ?? '', 'avatar avatar-sm') ?><div><strong><?= e($ev['employee_name']) ?></strong><small<?= pm_department_attrs($ev['department_name'] ?? null) ?>><?= e($ev['department_name'] ?: '—') ?></small></div></div></td>
                <td class="eval-cell"><div class="eval-caption"><?= $evalLabel('ui.evaluation_type') ?></div><?= e($ev['type_name'] ?: '—') ?></td>
                <td class="eval-cell"><div class="eval-caption"><?= $evalLabel('ui.period') ?></div><?= e($ev['cycle_name'] ?: ($ev['period'] ?: '—')) ?><?php if($ev['cycle_id']): ?><small class="evaluation-cycle-hint">Ciclo de desempeño</small><?php endif; ?></td>
                <td class="eval-cell"><div class="eval-caption"><?= $evalLabel('ui.score_2') ?></div>
                  <?php if ($proposedForMe): ?><span class="text-muted">Pendiente de conversación</span>
                  <?php elseif ($ev['score'] !== null): ?>
                    <div class="score-cell">
                      <div class="perf-bar"><div class="perf-fill" style="width:<?= min(100,(float)$ev['score']) ?>%"></div></div>
                      <b><?= (float)$ev['score'] ?></b>
                    </div>
                    <?php if ($ev['auto_score'] !== null && $ev['evaluator_score'] !== null): ?>
                      <div style="font-size:11px;color:#94a3b8;margin-top:2px" title="Auto (asignaciones) + evaluador, según la metodología">
                        <?= $evalLabel('evaluation.scores',['auto'=>(float)$ev['auto_score'],'manual'=>(float)$ev['evaluator_score']]) ?>
                      </div>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="text-muted">—</span>
                  <?php endif; ?>
                </td>
                <?php if ($scoringEnabled): ?>
                <td class="eval-cell"><div class="eval-caption"><?= $evalLabel('ui.assignments') ?></div>
                  <?php if ($scE && (int)$scE['max'] > 0): ?>
                    <div class="score-cell"><div class="perf-bar"><div class="perf-fill" style="width:<?= min(100,((float)$scE['total'] / (int)$scE['max']) * 100) ?>%;background:var(--purple)"></div></div><b><?= (float)$scE['auto'] ?><small>/100</small></b></div>
                    <div style="font-size:11px;color:#94a3b8;margin-top:2px"><?= $evalLabel($scE['cycle'] ? 'evaluation.cycle_weight' : 'evaluation.weight', ['weight'=>(int)$scE['weight']]) ?></div>
                  <?php else: ?>
                    <span class="text-muted">—</span>
                  <?php endif; ?>
                </td>
                <?php endif; ?>
                <td class="eval-cell"><div class="eval-caption"><?= $evalLabel('ui.status') ?></div><?= badge($ev['status']) ?></td>
                <td class="eval-cell"><div class="eval-caption"><?= $evalLabel('ui.evaluator') ?></div><?= e($ev['evaluator_name'] ?: '—') ?></td>
                <td class="eval-cell"><div class="eval-caption"><?= $evalLabel('ui.actions') ?></div>
                  <div class="row-actions" style="display:flex;gap:6px">
                    <?php if($ev['cycle_id'] && !$proposedForMe): ?><a class="btn btn-ghost btn-small" href="evaluation-review.php?id=<?= (int)$ev['id'] ?>" title="Revisar resultados y comportamientos"><i data-lucide="clipboard-check"></i> Revisión</a><?php if(isset($finalizationMap[(int)$ev['id']])): ?><a class="btn btn-ghost btn-small" href="evaluation-finalization.php?id=<?= (int)$ev['id'] ?>">Reunión y desarrollo</a><?php endif; ?><?php endif; ?>
                    <?php if ($canEdit && !isset($finalizationMap[(int)$ev['id']])): ?>
                      <select class="form-select" aria-label="Estado" onchange="evalStatus(<?= (int)$ev['id'] ?>, this.value)">
                        <option value="">Estado…</option>
                        <?php foreach ($statusMapEval as $sv => $sl): ?>
                          <?php if ($sv !== $ev['status'] && !($sv==='completada' && $ev['cycle_id'] && !$ev['has_cycle_review'])): ?><option value="<?= $sv ?>"><?= $sl ?></option><?php endif; ?>
                        <?php endforeach; ?>
                      </select>
                      <?php if(!$ev['cycle_id'] || $ev['has_cycle_review']): ?><button type="button" class="btn btn-ghost btn-small" title="Calificar" onclick="evalScore(<?= (int)$ev['id'] ?>, <?= $ev['evaluator_score'] !== null ? (float)$ev['evaluator_score'] : 'null' ?>, <?= $scE ? (float)$scE['auto'] : 'null' ?>)"><i data-lucide="star"></i></button><?php endif; ?>
                      <button type="button" class="btn btn-ghost btn-small" title="Editar" onclick="evalEdit(<?= (int)$ev['id'] ?>)"><i data-lucide="pencil"></i></button>
                    <?php endif; ?>
                    <?php if($canEdit && ($finalizationMap[(int)$ev['id']]??'')==='changes_requested'): ?><button type="button" class="btn btn-outline btn-small" onclick="evalScore(<?= (int)$ev['id'] ?>, <?= $ev['evaluator_score']!==null?(float)$ev['evaluator_score']:'null' ?>, <?= $scE?(float)$scE['auto']:'null' ?>)">Revisar nota</button><?php endif; ?>
                    <?php if ($canDel): ?>
                      <button type="button" class="btn btn-ghost btn-small" title="Eliminar" onclick="evalDelete(<?= (int)$ev['id'] ?>)"><i data-lucide="trash-2"></i></button>
                    <?php endif; ?>
                  </div>
                  <?php if ($ackAvailable && $ev['status'] === 'completada' && !isset($finalizationMap[(int)$ev['id']])): ?>
                    <?php if ($ev['acknowledged_at']): ?>
                      <small class="evaluation-ack"><?= $evalLabel('ui.read_on') ?> <?= $evalDate($ev['acknowledged_at']) ?></small>
                    <?php elseif ((int)$ev['employee_id'] === my_employee_id()): ?>
                      <form method="post" action="actions/evaluations.php" class="evaluation-ack-form">
                        <?= csrf_field() ?><input type="hidden" name="action" value="acknowledge"><input type="hidden" name="evaluation_id" value="<?= (int)$ev['id'] ?>">
                        <button type="submit" class="btn btn-ghost btn-small">Confirmar lectura</button>
                      </form>
                    <?php else: ?><small class="text-muted">Sin constancia de lectura</small><?php endif; ?>
                  <?php endif; ?>
                  <?php if (!$proposedForMe && !empty($versionMap[(int)$ev['id']])): ?>
                    <details class="evaluation-version-list"><summary><?= $evalLabel('evaluation.history', ['count'=>count($versionMap[(int)$ev['id']])]) ?></summary>
                      <?php foreach ($versionMap[(int)$ev['id']] as $version): $state = json_decode((string)$version['snapshot_json'], true) ?: []; ?>
                        <div>
                          <?= $evalDate($version['changed_at']) ?> ·
                          <?= isset($evalReasonKeys[$version['change_reason']]) ? $evalLabel($evalReasonKeys[$version['change_reason']]) : e($version['change_reason']) ?> ·
                          <?= isset($evalStatusKeys[$state['status'] ?? '']) ? $evalLabel($evalStatusKeys[$state['status']]) : e($state['status'] ?? '—') ?> ·
                          <?= isset($state['score']) ? e($state['score']) . '/100' : $evalLabel('ui.no_score_2') ?>
                        </div>
                      <?php endforeach; ?>
                    </details>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
</table>
        </div>
      </div>

      <div class="modal-overlay" id="evalModal">
        <div class="modal">
          <div class="modal-header">
            <h2>Nueva evaluación</h2>
            <button class="modal-close" onclick="closeModal('evalModal')"><i data-lucide="x"></i></button>
          </div>
          <form class="modal-body" method="post" action="actions/evaluations.php">
        <?= csrf_field() ?>
            <?php assignment_recipient_field(); ?>
            <?php if($cycleReviewAvailable): ?><div class="form-group"><label>Ciclo de desempeño</label><select name="cycle_id" class="form-select"><option value="0">Evaluación sin plan vinculado</option><?php foreach($cycles as $c): if($c['status']==='cerrado' || ($planAgreementAvailable && $c['status']!=='activo')) continue; ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?></select><small class="text-muted">El período debe estar activo y el empleado debe haber recibido su plan aprobado. Después se revisan resultados y comportamientos antes de proponer la nota.</small></div><?php endif; ?>
            <div class="form-row">
              <div class="form-group">
                <label>Tipo de evaluación</label>
                <select name="type_id" class="form-select">
                  <?php foreach ($types as $t): ?>
                    <option value="<?= (int)$t['id'] ?>"><?= e($t['name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="form-group">
                <label>Período libre (si no eliges un ciclo)</label>
                <input type="text" name="period" class="form-input" placeholder="Q3 2026">
              </div>
            </div>
            <p class="text-muted">Cada empleado tendrá una evaluación individual. El sistema asignará su jefe o RR. HH. como evaluador.</p>
            <input type="hidden" name="status" value="pendiente">
            <div class="modal-footer">
              <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('evalModal')">Cancelar</button>
              <button type="submit" class="btn btn-primary btn-small">Crear evaluación</button>
            </div>
</form>
        </div>
      </div>

      <!-- Modal editar evaluación -->
      <div class="modal-overlay" id="evalEditModal">
        <div class="modal">
          <div class="modal-header">
            <h2>Editar evaluación</h2>
            <button class="modal-close" onclick="closeModal('evalEditModal')"><i data-lucide="x"></i></button>
          </div>
          <form class="modal-body" method="post" action="actions/evaluations.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="evaluation_id" id="evalEditId" value="">
            <div class="form-group">
              <label>Empleado a evaluar</label>
              <select name="employee_id" id="evalEditEmployee" class="form-select" required onchange="evalEditEmployeeChanged()">
                <option value="">Seleccionar empleado...</option>
                <?php foreach ($employees as $emp): ?>
                  <option value="<?= (int)$emp['id'] ?>"><?= e($emp['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-row">
              <div class="form-group">
                <label>Tipo de evaluación</label>
                <select name="type_id" id="evalEditType" class="form-select">
                  <option value="">Sin tipo</option>
                  <?php foreach ($types as $t): ?>
                    <option value="<?= (int)$t['id'] ?>"><?= e($t['name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="form-group">
                <label>Período libre</label>
                <input type="text" name="period" id="evalEditPeriod" class="form-input">
              </div>
            </div>
            <?php if($cycleReviewAvailable): ?><div class="form-group"><label>Ciclo de desempeño</label><select name="cycle_id" id="evalEditCycle" class="form-select"><option value="0">Sin plan vinculado</option><?php foreach($cycles as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?><?= $c['status']==='cerrado'?' · cerrado':'' ?></option><?php endforeach; ?></select></div><?php endif; ?>
            <div class="form-group">
              <label>Evaluador</label>
              <select name="evaluator_id" id="evalEditEvaluator" class="form-select">
                <option value="">Seleccionar evaluador...</option>
                <?php foreach ($employees as $emp): ?>
                  <option value="<?= (int)$emp['id'] ?>"><?= e($emp['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('evalEditModal')">Cancelar</button>
              <button type="submit" class="btn btn-primary btn-small">Guardar cambios</button>
            </div>
          </form>
        </div>
      </div>

      <!-- Modal registrar calificación -->
      <div class="modal-overlay" id="evalScoreModal">
        <div class="modal">
          <div class="modal-header">
            <h2>Calificación</h2>
            <button class="modal-close" onclick="closeModal('evalScoreModal')"><i data-lucide="x"></i></button>
          </div>
          <form class="modal-body" method="post" action="actions/evaluations.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="set_score">
            <input type="hidden" name="evaluation_id" id="evalScoreId" value="">
            <p class="text-muted" style="margin-top:0">La nota final combina el cumplimiento de asignaciones con la valoración del evaluador, según la metodología actual. En evaluaciones vinculadas, solo cuenta el trabajo del ciclo y contexto mostrados. Revisa primero sus resultados y comportamientos documentados.</p>
            <div id="evalAutoBox" class="jp-note jp-note-info" style="display:none;margin-bottom:16px;width:100%">
              <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:6px;width:100%">
                <strong>Cumplimiento de asignaciones</strong>
                <span class="badge badge-info">pesa <span id="evalAutoWeight">60</span>%</span>
              </div>
              <div class="score-cell" style="margin-top:8px">
                <div class="perf-bar" style="flex:1;max-width:220px"><div class="perf-fill" id="evalAutoFill" style="width:0%;background:var(--purple)"></div></div>
                <b><span id="evalAutoValue">—</span><small>/100</small></b>
              </div>
              <small class="text-muted" id="evalAutoItems" style="display:block;margin-top:4px"></small>
            </div>
            <div class="form-group">
              <label>Tu calificación (evaluador)</label>
              <input type="number" name="score" id="evalScoreValue" class="form-input" min="0" max="100" step="0.1" required oninput="evalPreview()">
            </div>
            <div class="jp-note jp-note-success" id="evalFinalBox" style="display:none">
              <strong>Nota final: <span id="evalFinalValue">—</span> / 100</strong>
              <small class="text-muted" style="display:block" id="evalFinalFormula"></small>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('evalScoreModal')">Cancelar</button>
              <button type="submit" class="btn btn-primary btn-small">Guardar</button>
            </div>
          </form>
        </div>
      </div>

      <script>
        window.__EVALUATIONS__ = <?= json_encode($evaluations, JSON_UNESCAPED_UNICODE) ?>;
        window.__SCOREMAP__ = <?= json_encode($scoreMap, JSON_UNESCAPED_UNICODE) ?>;
        window.__DEPT_EVALUATORS__ = <?= json_encode($deptEvaluatorMap, JSON_UNESCAPED_UNICODE) ?>;
        window.__EMP_EVALUATOR__ = <?= json_encode($empEvaluatorMap, JSON_UNESCAPED_UNICODE) ?>;
        window.evalById = function (id) { return (window.__EVALUATIONS__ || []).find(function (e) { return String(e.id) === String(id); }); };

        // ---- Evaluador automático: jefe de departamento o RRHH ----
        function evalHint(key, name = '') {
          const hint = document.getElementById('evalNewEvaluatorHint');
          if (!hint) return;
          Object.assign(hint.dataset, {pmKey:key, name});
          hint.textContent = window.pmText(key, {name});
        }
        function evalNewOpen() {
          var form = document.querySelector('#evalModal form');
          if (form) form.reset();
          openModal('evalModal');
        }

        function evalDeptOnChange() {
          var dept = parseInt(document.getElementById('evalNewDept').value, 10) || 0;
          var empSel = document.getElementById('evalNewEmployee');
          for (var i = 1; i < empSel.options.length; i++) {
            var od = parseInt(empSel.options[i].getAttribute('data-dept'), 10) || 0;
            empSel.options[i].style.display = (dept === 0 || od === dept) ? '' : 'none';
          }
          empSel.value = '';
          if (dept) {
            setEvalNewEvaluator(window.__DEPT_EVALUATORS__[dept] || 0);
          } else {
            document.getElementById('evalNewEvaluator').value = '';
            evalHint('ui.assigned_to_the_department_head_or_hr_when_you_choose_t');
          }
        }

        function evalEmpOnChange() {
          var empId = parseInt(document.getElementById('evalNewEmployee').value, 10) || 0;
          if (!empId) return;
          var evaluator = (window.__EMP_EVALUATOR__ && typeof window.__EMP_EVALUATOR__[empId] === 'number')
            ? window.__EMP_EVALUATOR__[empId]
            : 0;
          setEvalNewEvaluator(evaluator);
        }

        function evalEditEmployeeChanged() {
          var empId = parseInt(document.getElementById('evalEditEmployee').value, 10) || 0;
          var evaluator = window.__EMP_EVALUATOR__ && window.__EMP_EVALUATOR__[empId] || 0;
          document.getElementById('evalEditEvaluator').value = evaluator ? String(evaluator) : '';
        }

        function setEvalNewEvaluator(empId) {
          var sel  = document.getElementById('evalNewEvaluator');
          if (empId && sel.querySelector('option[value="' + empId + '"]')) {
            sel.value = String(empId);
            var txt = sel.options[sel.selectedIndex] ? sel.options[sel.selectedIndex].text : '';
            evalHint('evaluation.auto', txt);
          } else {
            sel.value = '';
            evalHint('ui.no_department_head_or_hr_is_assigned_choose_an_evaluato');
          }
        }

        function evalEdit(id) {
          var e = window.evalById(id);
          if (!e) { alert('No se pudo cargar la evaluación.'); return; }
          document.getElementById('evalEditId').value = id;
          document.getElementById('evalEditEmployee').value = e.employee_id || '';
          document.getElementById('evalEditType').value = e.type_id || '';
          document.getElementById('evalEditPeriod').value = e.period || '';
          if(document.getElementById('evalEditCycle')) document.getElementById('evalEditCycle').value = e.cycle_id || '0';
          document.getElementById('evalEditEvaluator').value = e.evaluator_id || '';
          openModal('evalEditModal');
        }

        function evalPreview() {
          var input = document.getElementById('evalScoreValue');
          var manual = parseFloat(input.value);
          if (isNaN(manual)) { manual = 0; }
          manual = Math.max(0, Math.min(100, manual));
          var sc = window.__currentAuto || null;
          if (!sc) {
            document.getElementById('evalFinalBox').style.display = 'none';
            return;
          }
          var auto = Number(sc.auto);
          var w = Number(sc.weight);
          var final = Math.round((auto * (w / 100) + manual * ((100 - w) / 100) + 1e-10) * 100) / 100;
          var lang = window.APP_LOCALE || 'en';
          var format = n => n.toLocaleString(lang,{minimumFractionDigits:1,maximumFractionDigits:2});
          document.getElementById('evalFinalValue').innerText = format(final);
          document.getElementById('evalFinalFormula').innerText = format(auto) + ' × ' + w.toLocaleString(lang) + '% + ' + ({es:'evaluador',en:'evaluator',fr:'évaluateur'}[lang]) + ' ' + format(manual) + ' × ' + (100 - w).toLocaleString(lang) + '%';
          document.getElementById('evalFinalBox').style.display = final >= 0 ? 'block' : 'none';
        }

        document.addEventListener('pm:language-changed', function () {
          const box = document.getElementById('evalFinalBox');
          if (box && box.style.display === 'block') evalPreview();
        });

        function evalScore(id, prev, auto) {
          var e = window.evalById(id);
          var sc = null;
          if (e && window.__SCOREMAP__ && String(e.id) in window.__SCOREMAP__) {
            sc = window.__SCOREMAP__[String(e.id)];
          }
          document.getElementById('evalScoreId').value = id;

          var box = document.getElementById('evalAutoBox');
          if (sc && typeof auto === 'number') {
            box.style.display = 'block';
            document.getElementById('evalAutoValue').innerText = sc.auto.toFixed(1);
            document.getElementById('evalAutoWeight').innerText = sc.weight;
            document.getElementById('evalAutoFill').style.width = Math.min(100, sc.auto) + '%';
            const items = document.getElementById('evalAutoItems');
            if (sc.items) {
              const ratio = item => item ? item.done + '/' + item.total : '0/0';
              Object.assign(items.dataset, {pmKey:'evaluation.items', tasks:ratio(sc.items.tasks),
                objectives:ratio(sc.items.objectives), deliverables:ratio(sc.items.deliverables)});
              items.textContent = window.pmText(items.dataset.pmKey, items.dataset);
            } else {
              delete items.dataset.pmKey;
              items.textContent = '';
            }
          } else {
            box.style.display = 'none';
          }
          window.__currentAuto = sc;

          var saved = (prev !== undefined && prev !== null && prev !== '') ? prev : null;
          document.getElementById('evalScoreValue').value = saved !== null ? saved : '';
          document.getElementById('evalFinalBox').style.display = 'none';
          if (saved !== null) evalPreview();
          openModal('evalScoreModal');
        }

        function evalStatus(id, status) {
          if (!status) return;
          const keys = <?= json_encode($evalStatusKeys) ?>;
          if (!keys[status] || !confirm(window.pmText('evaluation.confirm', {status:window.pmText(keys[status])}))) return;
          evalSubmit('actions/evaluations.php', { action: 'set_status', evaluation_id: id, status: status });
        }

        function evalDelete(id) {
          if (!confirm('¿Eliminar esta evaluación? Esta acción no se puede deshacer.')) return;
          evalSubmit('actions/evaluations.php', { action: 'delete', evaluation_id: id });
        }

        function evalSubmit(url, data) {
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

        window.evalEdit = evalEdit;
        window.evalScore = evalScore;
        window.evalStatus = evalStatus;
        window.evalDelete = evalDelete;
        window.evalSubmit = evalSubmit;
        window.evalDeptOnChange = evalDeptOnChange;
        window.evalEmpOnChange = evalEmpOnChange;
        window.evalEditEmployeeChanged = evalEditEmployeeChanged;
        window.evalNewOpen = evalNewOpen;
      </script>
<?php require __DIR__ . '/partials/evaluation-contributions-summary.php'; require_once __DIR__ . '/partials/footer.php'; ?>

