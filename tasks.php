<?php
/**
 * Tareas - tablero kanban por estado.
 * Conectada a la base de datos real.
 */
require_once __DIR__ . '/includes/boot.php';
require_once __DIR__ . '/includes/branding.php';
require_login();
require_once __DIR__ . '/includes/work_progress.php';
require_permission('tareas.ver');

$user = $GLOBALS['current_user'];
$companyId = current_company_id();
$directSupervisors = direct_supervisor_map($companyId);
$employeeOptionsScope = employee_scope_sql('e.id');
$objectiveOptionsScope = resource_scope_sql('objectives','objectives');
$taskOptionsScope = resource_scope_sql('tasks','tasks');

// Migración idempotente: asegura las columnas de nota/clasificación de la entrega ligada.
deliverables_ensure_review_schema();

// Alcance personal: Employee/Manager ven solo sus tareas
$scope = '';
if (personal_scope()) {
    $scope = ' AND t.assignee_id = ' . my_employee_id();
}
$scope = ' AND ' . resource_scope_sql('tasks','t');

// ---- Filtros (GET), mantienen el estado en la URL ----
$fTitle  = trim($_GET['q'] ?? '');
$fStatus = in_array($_GET['status'] ?? '', ['pendiente', 'en_progreso', 'en_revision', 'completada'], true) ? $_GET['status'] : '';
$fPrior  = in_array($_GET['priority'] ?? '', ['alta', 'media', 'baja'], true) ? $_GET['priority'] : '';
$fAssig  = (int)($_GET['assignee'] ?? 0);
$fObj    = (int)($_GET['objective'] ?? 0);
$fTask   = (int)($_GET['task'] ?? 0);
$fDue    = in_array($_GET['due'] ?? '', ['hoy','dia_anterior','vencidas','semana','dos_semanas','antiguas'], true) ? $_GET['due'] : '';

$filterSql = '';
$filterParams = [];
if ($fTitle !== '') {
    $filterSql .= ' AND t.title LIKE ?';
    $filterParams[] = '%' . $fTitle . '%';
}
if ($fStatus !== '') {
    $filterSql .= ' AND t.status = ?';
    $filterParams[] = $fStatus;
}
if ($fPrior !== '') {
    $filterSql .= ' AND t.priority = ?';
    $filterParams[] = $fPrior;
}
if ($fAssig > 0) {
    $filterSql .= ' AND t.assignee_id = ?';
    $filterParams[] = $fAssig;
}
if ($fObj > 0) {
    $filterSql .= ' AND t.objective_id = ?';
    $filterParams[] = $fObj;
}
if ($fTask > 0) {
    $filterSql .= ' AND t.id = ?';
    $filterParams[] = $fTask;
}
if ($fDue === 'vencidas') {
    $filterSql .= ' AND t.due_date IS NOT NULL AND t.due_date < ? AND t.status <> "completada"';
    $filterParams[] = date('Y-m-d');
} elseif ($fDue === 'hoy') {
    $filterSql .= ' AND t.due_date IS NOT NULL AND t.due_date = ?';
    $filterParams[] = date('Y-m-d');
} elseif ($fDue === 'dia_anterior') {
    $filterSql .= ' AND t.due_date IS NOT NULL AND t.due_date = ? AND t.status <> "completada"';
    $filterParams[] = date('Y-m-d', strtotime('-1 day'));
} elseif ($fDue === 'semana') {
    $filterSql .= ' AND t.due_date IS NOT NULL AND t.due_date >= ? AND t.due_date <= ? AND t.status <> "completada"';
    $filterParams[] = date('Y-m-d', strtotime('-7 days'));
    $filterParams[] = date('Y-m-d', strtotime('-1 day'));
} elseif ($fDue === 'dos_semanas') {
    $filterSql .= ' AND t.due_date IS NOT NULL AND t.due_date >= ? AND t.due_date <= ? AND t.status <> "completada"';
    $filterParams[] = date('Y-m-d', strtotime('-14 days'));
    $filterParams[] = date('Y-m-d', strtotime('-8 days'));
} elseif ($fDue === 'antiguas') {
    $filterSql .= ' AND t.due_date IS NOT NULL AND t.due_date < ? AND t.status <> "completada"';
    $filterParams[] = date('Y-m-d', strtotime('-14 days'));
}

// Empresa + alcance + filtros
$baseWhere = "t.company_id = $companyId$scope$filterSql";
$stats = [
    'total'     => (int)Database::value("SELECT COUNT(*) FROM tasks t WHERE $baseWhere", $filterParams),
    'en_progreso' => (int)Database::value("SELECT COUNT(*) FROM tasks t WHERE $baseWhere AND t.status='en_progreso'", $filterParams),
    'completadas' => (int)Database::value("SELECT COUNT(*) FROM tasks t WHERE $baseWhere AND t.status='completada'", $filterParams),
    'pendientes'  => (int)Database::value("SELECT COUNT(*) FROM tasks t WHERE $baseWhere AND t.status='pendiente'", $filterParams),
];

// ---- Tareas agrupadas por status para el kanban ----
$tasks = Database::query(
    "SELECT t.id, t.title, t.description, t.acceptance_criteria, t.evidence_notes, t.assignment_id,
            t.priority, t.status, t.due_date, t.assignee_id, t.objective_id,
            u.name AS assignee_name, u.avatar AS assignee_avatar,
            o.title AS objective_title,
            ucreator.id AS created_by_user_id,
            ucreator.name AS created_by_name,
            (SELECT del.status FROM deliverables del WHERE del.task_id = t.id AND del.employee_id = t.assignee_id ORDER BY del.id DESC LIMIT 1) AS delivery_status,
            (SELECT del.final_score FROM deliverables del WHERE del.task_id = t.id AND del.employee_id = t.assignee_id ORDER BY del.id DESC LIMIT 1) AS delivery_score,
            (SELECT del.classification FROM deliverables del WHERE del.task_id = t.id AND del.employee_id = t.assignee_id ORDER BY del.id DESC LIMIT 1) AS delivery_classification
     FROM tasks t
     LEFT JOIN employees emp ON emp.id = t.assignee_id AND emp.company_id = t.company_id
     LEFT JOIN users u ON u.id = emp.user_id
     LEFT JOIN objectives o ON o.id = t.objective_id AND o.company_id = t.company_id
     LEFT JOIN employees ecreator ON ecreator.id = t.created_by
     LEFT JOIN users ucreator ON ucreator.id = ecreator.user_id
     WHERE $baseWhere
     ORDER BY FIELD(t.status,'pendiente','en_progreso','en_revision','completada'),
              t.due_date IS NULL ASC, t.due_date ASC,
              FIELD(t.priority,'alta','media','baja'), t.id DESC",
    $filterParams
);
$byStatus = ['pendiente' => [], 'en_progreso' => [], 'en_revision' => [], 'completada' => []];
foreach ($tasks as $t) {
    $byStatus[$t['status']][] = $t;
}

// ---- Reaperturas de tareas vencidas ----
$reaperturas = Database::query(
    "SELECT task_id, employee_id, status, points, reason, requested_at
     FROM task_reaperturas
     WHERE company_id = ?
     ORDER BY requested_at DESC",
    [$companyId]
) ?: [];
$reaperturaByTask = [];
foreach ($reaperturas as $re) {
    $key = (int)$re['task_id'] . '|' . (int)$re['employee_id'];
    if (!isset($reaperturaByTask[$key])) {
        $reaperturaByTask[$key] = $re;
    }
}

// ---- Reaperturas pendientes que el jefe puede resolver ----
$uidForBoss = (int)($user['id'] ?? 0);
$pendingReaps = [];
if (can('tareas.ver')) {
    $pendingRows = Database::query(
        "SELECT rp.id, rp.task_id, rp.employee_id, rp.reason, rp.requested_at,
                t.title AS task_title, t.created_by, t.due_date,
                u.name AS employee_name
         FROM task_reaperturas rp
         JOIN tasks t ON t.id = rp.task_id
         LEFT JOIN employees e ON e.id = rp.employee_id
         LEFT JOIN users u ON u.id = e.user_id
         WHERE rp.company_id = ? AND rp.status = 'pendiente'
         ORDER BY rp.requested_at ASC",
        [$companyId]
    ) ?: [];
    // El ejecutivo de mayor nivel de la empresa
    $topBoss = Database::row(
        'SELECT u.id AS user_id FROM employees e JOIN users u ON u.id = e.user_id
         LEFT JOIN roles r ON r.id = u.role_id
         WHERE e.company_id = ? ORDER BY r.level DESC, e.id ASC LIMIT 1',
        [$companyId]
    );
    $topBossUid = $topBoss ? (int)$topBoss['user_id'] : 0;
    foreach ($pendingRows as $p) {
        // Es jefe si creó la tarea o es el ejecutivo de mayor nivel
        $isBoss = $topBossUid === $uidForBoss;
        if (!$isBoss && (int)$p['created_by'] > 0) {
            $creator = Database::row(
                'SELECT u.id AS user_id FROM employees e JOIN users u ON u.id = e.user_id WHERE e.id = ?',
                [(int)$p['created_by']]
            );
            $isBoss = $creator && (int)$creator['user_id'] === $uidForBoss;
        }
        if ($isBoss && scoped_resource('tasks', $p['task_id'], true)) {
            $pendingReaps[] = $p;
        }
    }
}

$myEmpId = my_employee_id();

// ---- Avisos / panel de alertas ----
$today      = date('Y-m-d');
$riskScope = ' AND ' . resource_scope_sql('tasks','tasks');
$overdueCnt = (int)Database::value(
    "SELECT COUNT(*) FROM tasks WHERE company_id = $companyId AND status <> 'completada'
     AND due_date IS NOT NULL AND due_date < '$today'$riskScope"
);
$dueTodayCnt = (int)Database::value(
    "SELECT COUNT(*) FROM tasks WHERE company_id = $companyId AND status <> 'completada'
     AND due_date = '$today'$riskScope"
);
$riskCnt = (int)Database::value(
    "SELECT COUNT(*) FROM objectives WHERE company_id = $companyId AND $objectiveOptionsScope AND status = 'en_riesgo' AND progress < 100"
);

// Superior por defecto de la empresa (fallback si la tarea no registra quién la asignó)
$topSup = Database::row(
    "SELECT u.id AS sup_user_id, u.name AS sup_name
     FROM employees e JOIN users u ON u.id = e.user_id
     LEFT JOIN roles r ON r.id = u.role_id
     WHERE e.company_id = $companyId
     ORDER BY r.level DESC, e.id ASC LIMIT 1"
);

// mapas de prioridad -> badge
$priorityMap = [
    'alta'  => 'badge-warning',
    'media' => 'badge-info',
    'baja'  => 'badge-secondary',
];
$avatarColors = ['#dbeafe','#fce7f3','#dcfce7','#f5f3ff','#fef3c7','#e0e7ff'];

// ---- Selects del modal ----
$employees = Database::query(
    "SELECT e.id, u.name FROM employees e JOIN users u ON u.id=e.user_id WHERE e.company_id = $companyId AND $employeeOptionsScope ORDER BY u.name"
);
$objectives = Database::query(
    "SELECT id, title FROM objectives WHERE company_id = $companyId AND $objectiveOptionsScope ORDER BY title"
);

// ---- Requisitos de aceptación por tarea (los ve el asignado antes de entregar) ----
task_eval_ensure_schema();
$reqByTask = [];
$reqTaskIds = array_values(array_unique(array_filter(array_map(
    fn($t) => (int)($t['id'] ?? 0),
    $tasks
))));
if ($reqTaskIds) {
    $inIds = implode(',', array_map('intval', $reqTaskIds));
    $rows = Database::query(
        "SELECT id, task_id, label, description, is_required, evidence_expected, sort_order
         FROM task_requirements
         WHERE company_id = ? AND task_id IN ($inIds)
           AND label NOT LIKE '[retirado]%'
         ORDER BY task_id, sort_order, id",
        [$companyId]
    ) ?: [];
    foreach ($rows as $r) $reqByTask[(int)$r['task_id']][] = $r;
}

// ---- Cambios de alcance / fecha registrados por tarea ----
$scopeByTask = [];
if ($reqTaskIds) {
    $inIds = implode(',', array_map('intval', $reqTaskIds));
    $srows = Database::query(
        "SELECT task_id, field_name, old_value, new_value, reason, created_at
         FROM task_scope_changes
         WHERE company_id = ? AND task_id IN ($inIds)
         ORDER BY id DESC LIMIT 200",
        [$companyId]
    ) ?: [];
    $scopeFieldLabel = [
        'due_date'            => 'Fecha límite',
        'acceptance_criteria' => 'Criterios de aceptación',
        'evidence_notes'      => 'Evidencia esperada',
        'requirements'        => 'Requisitos',
    ];
    foreach ($srows as $s) {
        $scopeByTask[(int)$s['task_id']][] = [
            'label'      => $scopeFieldLabel[$s['field_name']] ?? $s['field_name'],
            'old_value'  => $s['old_value'],
            'new_value'  => $s['new_value'],
            'reason'     => $s['reason'],
            'created_at' => fecha($s['created_at'], 'd M Y H:i'),
        ];
    }
}

$active_page = 'tasks';
$page_title = 'Tareas';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="page-header">
        <div>
          <h1>Tareas</h1>
          <p class="page-subtitle">En cada columna: primero las fechas más antiguas, luego las próximas y al final las tareas sin fecha. A igual fecha, mayor prioridad.</p>
        </div>
<div class="page-actions">
          <?php if (can('tareas.crear')): ?>
            <button class="btn btn-primary btn-small" onclick="openModal('taskModal')"><i data-lucide="plus"></i> Nueva tarea</button>
          <?php endif; ?>
        </div>
</div>

<?php if ($overdueCnt > 0 || $dueTodayCnt > 0 || $riskCnt > 0): ?>
<div class="card task-alert-card">
  <div class="card-header">
    <h3 style="margin:0"><i data-lucide="bell" style="width:16px;height:16px"></i> Avisos que requieren tu atención</h3>
  </div>
  <div style="display:flex;flex-wrap:wrap;gap:12px;padding:4px 8px 12px">
    <?php if ($overdueCnt > 0): ?>
      <span class="badge badge-warning" style="font-size:13px;padding:8px 12px;line-height:1.4">
        <i data-lucide="alert-triangle" style="width:14px;height:14px"></i>
        Tareas vencidas: <strong><?= $overdueCnt ?></strong> — te invitamos a revisarlas para retomarlas.
      </span>
    <?php endif; ?>
    <?php if ($dueTodayCnt > 0): ?>
      <span class="badge badge-info" style="font-size:13px;padding:8px 12px;line-height:1.4">
        <i data-lucide="clock" style="width:14px;height:14px"></i>
        Vencen hoy: <strong><?= $dueTodayCnt ?></strong>
      </span>
    <?php endif; ?>
    <?php if ($riskCnt > 0): ?>
      <span class="badge badge-warning" style="font-size:13px;padding:8px 12px;line-height:1.4">
        <i data-lucide="target" style="width:14px;height:14px"></i>
        Objetivos en riesgo: <strong><?= $riskCnt ?></strong> — aún estás a tiempo de cumplirlos.
      </span>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>

      <form data-live-filter method="get" action="tasks.php" class="task-filters">
        <div class="form-group" style="margin:0">
          <label>Buscar</label>
          <input type="text" name="q" class="form-input" placeholder="Título..." value="<?= e($fTitle) ?>">
        </div>
        <div class="form-group" style="margin:0">
          <label>Estado</label>
          <select name="status" class="form-select">
            <option value="">Todos</option>
            <option value="pendiente" <?= $fStatus === 'pendiente' ? 'selected' : '' ?>>Pendientes</option>
            <option value="en_progreso" <?= $fStatus === 'en_progreso' ? 'selected' : '' ?>>En progreso</option>
            <option value="en_revision" <?= $fStatus === 'en_revision' ? 'selected' : '' ?>>En revisión</option>
            <option value="completada" <?= $fStatus === 'completada' ? 'selected' : '' ?>>Completadas</option>
          </select>
        </div>
        <div class="form-group" style="margin:0">
          <label>Prioridad</label>
          <select name="priority" class="form-select">
            <option value="">Todas</option>
            <option value="alta" <?= $fPrior === 'alta' ? 'selected' : '' ?>>Alta</option>
            <option value="media" <?= $fPrior === 'media' ? 'selected' : '' ?>>Media</option>
            <option value="baja" <?= $fPrior === 'baja' ? 'selected' : '' ?>>Baja</option>
          </select>
        </div>
        <div class="form-group" style="margin:0">
          <label>Asignado a</label>
          <select name="assignee" class="form-select">
            <option value="">Todos</option>
            <?php foreach ($employees as $emp): ?>
              <option value="<?= (int)$emp['id'] ?>" <?= $fAssig === (int)$emp['id'] ? 'selected' : '' ?>><?= e($emp['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group" style="margin:0">
          <label>Objetivo</label>
          <select name="objective" class="form-select">
            <option value="">Todos</option>
            <?php foreach ($objectives as $ob): ?>
              <option value="<?= (int)$ob['id'] ?>" <?= $fObj === (int)$ob['id'] ? 'selected' : '' ?> data-work-text><?= e($ob['title']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group" style="margin:0">
          <label>Fecha</label>
          <select name="due" class="form-select">
            <option value="">Todas</option>
            <option value="hoy" <?= $fDue === 'hoy' ? 'selected' : '' ?>>Vencen hoy</option>
            <option value="dia_anterior" <?= $fDue === 'dia_anterior' ? 'selected' : '' ?>>Día anterior</option>
            <option value="vencidas" <?= $fDue === 'vencidas' ? 'selected' : '' ?>>Vencidas</option>
            <option value="semana" <?= $fDue === 'semana' ? 'selected' : '' ?>>Semana anterior</option>
            <option value="dos_semanas" <?= $fDue === 'dos_semanas' ? 'selected' : '' ?>>Hace +1 a 2 semanas</option>
            <option value="antiguas" <?= $fDue === 'antiguas' ? 'selected' : '' ?>>Hace +2 semanas</option>
          </select>
        </div>
        <div class="task-filter-actions">
          <button type="submit" class="btn btn-primary btn-small"><i data-lucide="filter"></i> Filtrar</button>
          <a href="tasks.php" class="btn btn-ghost btn-small" style="text-decoration:none">Limpiar</a>
        </div>
      </form>

      <?php if ($f = flash('success')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#dcfce7;color:#16a34a;border-radius:10px;padding:12px;display:block"><?= e($f) ?></div>
      <?php endif; ?>
<?php if ($err = flash('error')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#fee2e2;color:#dc2626;border-radius:10px;padding:12px;display:block"><?= e($err) ?></div>
      <?php endif; ?>

      <?php if ($pendingReaps): ?>
        <div class="card" style="margin-bottom:20px;border:1px solid #fef3c7;background:#fffbeb">
          <div class="card-header">
            <h3><i data-lucide="rotate-ccw" style="vertical-align:-3px"></i> Reaperturas pendientes de aprobación</h3>
          </div>
          <div style="display:flex;flex-direction:column;gap:12px">
            <?php foreach ($pendingReaps as $pr): ?>
              <div style="display:flex;gap:12px;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;padding:12px;border:1px solid #f1f5f9;border-radius:12px;background:#fff">
                <div style="flex:1;min-width:200px">
                  <strong data-work-text><?= e($pr['task_title']) ?></strong>
                  <div style="font-size:13px;color:#64748b;margin-top:4px">
                    <span>Empleado: <b><?= e($pr['employee_name'] ?: '—') ?></b></span>
                    <span style="margin-left:10px">Vencida: <b><?= e(fecha($pr['due_date'], 'd M Y')) ?></b></span>
                    <span style="margin-left:10px">Solicitada: <b><?= e(fecha($pr['requested_at'], 'd M Y')) ?></b></span>
                    <div style="margin-top:6px;color:#475569">Motivo: <?= e($pr['reason']) ?></div>
                  </div>
                </div>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                  <form method="post" action="actions/task_reapertura.php" style="display:flex;gap:6px;align-items:center">
                    <?= csrf_field() ?>
<input type="hidden" name="action" value="aprobar">
                    <input type="hidden" name="id" value="<?= (int)$pr['id'] ?>">
                    <select name="points" class="form-select" style="font-size:12px;padding:6px 8px">
                      <option value="otorgar">Dar puntos</option>
                      <option value="quitar">Quitar puntos</option>
                    </select>
                    <button type="submit" class="btn btn-success btn-small">Aprobar</button>
                  </form>
                  <form method="post" action="actions/task_reapertura.php" style="display:inline">
                    <?= csrf_field() ?>
<input type="hidden" name="action" value="denegar">
                    <input type="hidden" name="id" value="<?= (int)$pr['id'] ?>">
                    <button type="submit" class="btn btn-ghost btn-small" onclick="return confirm('¿Denegar esta reapertura?')">Denegar</button>
                  </form>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <div class="stats-cards stats-cards-sm task-stats" style="margin-bottom:24px">
        <div class="stat-card">
          <div class="stat-icon blue"><i data-lucide="list-checks"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $stats['total'] ?></span>
            <span class="stat-label">Totales</span>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon green"><i data-lucide="play"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $stats['en_progreso'] ?></span>
            <span class="stat-label">En progreso</span>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon purple"><i data-lucide="check"></i></div>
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
      </div>

      <?php if (can('tareas.crear')): ?><div class="task-followup-link"><a class="btn btn-outline btn-small" href="assigned-work.php?type=tasks"><i data-lucide="clipboard-list"></i> Seguimiento de asignaciones</a></div><?php endif; ?>
      <h2 class="task-board-heading">Tablero de tareas</h2>
      <div class="kanban-board">
        <?php
        $cols = [
            'pendiente'   => ['Pendientes', '#94a3b8'],
            'en_progreso' => ['En progreso', company_brand_color(current_company_id())],
            'en_revision' => ['En revisión', '#f59e0b'],
            'completada'  => ['Completadas', '#16a34a'],
        ];
        foreach ($cols as $status => $col):
            $cards = $byStatus[$status];
        ?>
        <div class="kanban-column">
          <div class="kanban-header">
            <span class="kanban-dot" style="background:<?= $col[1] ?>"></span>
            <h3 id="task-column-<?= $status ?>"><?= $col[0] ?></h3>
            <span class="kanban-count"><?= count($cards) ?></span>
          </div>
          <div class="kanban-cards" role="region" aria-labelledby="task-column-<?= $status ?>" tabindex="0">
            <?php if (!$cards): ?>
              <div class="kanban-card"><p class="text-muted">Sin tareas.</p></div>
            <?php endif; ?>
<?php foreach ($cards as $i => $t):
                $isMine = $myEmpId > 0 && (int)$t['assignee_id'] === $myEmpId;
                $canDeliver = $isMine && can('entregables.ver');
                $supUid = (int)($t['created_by_user_id'] ?: ($topSup['sup_user_id'] ?? 0));
                $supName = $t['created_by_name'] ?: ($topSup['sup_name'] ?? 'Superior');
                $supMode = $supUid ? conversation_mode_with($supUid) : 'blocked';
                $canTalk = $isMine && $supMode !== 'blocked' && can('conversaciones.enviar');
$isOverdue = $status !== 'completada' && $t['due_date'] && $t['due_date'] < date('Y-m-d');
$reKey = (int)$t['id'] . '|' . my_employee_id();
$reap = $reaperturaByTask[$reKey] ?? null;
$canRequestReap = $isMine && $isOverdue && !$reap;
$cardCls = ($status === 'completada' ? ' kanban-done' : '') . ($isOverdue ? ' kanban-overdue' : '');
            ?>
              <div class="kanban-card<?= $cardCls ?>">
                <div class="kanban-topline">
                  <span class="<?= $priorityMap[$t['priority']] ?? 'badge-secondary' ?>"><?= ucfirst($t['priority']) ?></span>
                  <?php if ($isOverdue): ?>
                    <span class="badge badge-danger">Vencida</span>
                  <?php endif; ?>
                </div>
                <h4><a href="#" class="task-detail-link" onclick="event.preventDefault(); showTaskDetail(<?= (int)$t['id'] ?>);" data-work-text><?= e($t['title']) ?></a></h4>
                <?php if ($t['description']): ?><p data-work-text><?= e($t['description']) ?></p><?php endif; ?>
                <div class="kanban-footer">
                  <?= person_avatar_html($t['assignee_name'] ?? '', $t['assignee_avatar'] ?? '', 'avatar avatar-xs') ?>
                  <?php if ($t['objective_title']): ?><span data-work-text class="kanban-obj" title="Objetivo"><?= e($t['objective_title']) ?></span><?php endif; ?>
                  <span class="kanban-date"><?= fecha($t['due_date'], 'd M') ?></span>
                </div>
                <?php work_progress_field('task', $t, $t['assignee_id'], 'tasks.php'); ?>
                <?php $dlv = ['status' => $t['delivery_status'], 'final_score' => $t['delivery_score'], 'classification' => $t['delivery_classification']]; ?>
                <?php if ($canDeliver): ?>
                  <div class="kanban-deliver" style="margin-top:8px;padding-top:8px;border-top:1px solid #f1f5f9;display:flex;align-items:center;justify-content:space-between">
                    <?php if ($t['delivery_status'] === 'entregado'): ?>
                      <span class="badge badge-info">Entrega en revisión</span>
                    <?php elseif ($t['delivery_status'] === 'aprobado' || $t['delivery_status'] === 'completada'): ?>
                      <span class="badge badge-success">Entrega aprobada</span>
                    <?php elseif ($status !== 'completada'): ?>
                      <button type="button" class="btn btn-ghost btn-small" onclick="openModal('taskUploadModal'); document.getElementById('taskUploadTaskId').value=<?= (int)$t['id'] ?>">
                        <i data-lucide="upload"></i>
                        <?= $t['delivery_status'] === 'rechazado' ? 'Volver a entregar' : ($t['delivery_status'] === 'pendiente' ? 'Subir entrega' : 'Entregar tarea') ?>
                      </button>
                    <?php endif; ?>
                    <?= deliverable_score_badge($dlv) ?>
                  </div>
                <?php elseif (in_array($t['delivery_status'], ['aprobado', 'completada'], true)): ?>
                  <div class="kanban-deliver" style="margin-top:8px;padding-top:8px;border-top:1px solid #f1f5f9;display:flex;align-items:center;justify-content:space-between">
                    <span class="badge badge-success">Entrega aprobada</span>
                    <?= deliverable_score_badge($dlv) ?>
                  </div>
                <?php endif; ?>
                <?php if ($isMine && $reap): ?>
                  <div class="kanban-deliver" style="margin-top:6px;padding-top:6px;border-top:1px solid #f1f5f9">
                    <?php if ($reap['status'] === 'pendiente'): ?>
                      <span class="badge badge-warning">Reapertura en revisión</span>
                    <?php elseif ($reap['status'] === 'aprobada'): ?>
                      <span class="badge badge-success">Reapertura aprobada<?= $reap['points'] === 'quitar' ? ' (sin puntos)' : ' (con puntos)' ?></span>
                    <?php else: ?>
                      <span class="badge badge-danger">Reapertura denegada</span>
                    <?php endif; ?>
                  </div>
                <?php elseif ($canRequestReap): ?>
                  <div class="kanban-deliver" style="margin-top:6px;padding-top:6px;border-top:1px solid #f1f5f9">
                    <button type="button" class="btn btn-ghost btn-small" onclick="openReaperturaModal(<?= (int)$t['id'] ?>)">
                      <i data-lucide="rotate-ccw"></i> Solicitar reapertura
                    </button>
                  </div>
                <?php endif; ?>
              <?php if ($canTalk): ?>
                  <div class="kanban-deliver" style="margin-top:6px;padding-top:6px;border-top:1px solid #f1f5f9;display:flex;align-items:center;justify-content:space-between">
                    <?php if ($supMode === 'reason'): ?>
                      <button type="button" class="btn btn-ghost btn-small" onclick="openTaskReasonModal(<?= (int)$supUid ?>,'<?= e(addslashes($supName)) ?>',<?= (int)$t['id'] ?>)">
                        <i data-lucide="message"></i> Hablar con superior
                      </button>
                    <?php else: ?>
                      <a class="btn btn-ghost btn-small" style="text-decoration:none" href="<?= e(conv_open_href($supUid, $t['id'])) ?>">
                        <i data-lucide="message"></i> Hablar con superior
                      </a>
                    <?php endif; ?>
                  </div>
                <?php endif; ?>

                <?php $canMove = can('tareas.editar'); $canDel = can('tareas.eliminar'); ?>
                <?php if ($canMove || $canDel): ?>
                  <div class="kanban-actions" style="margin-top:8px;padding-top:8px;border-top:1px solid #f1f5f9;display:flex;gap:6px;flex-wrap:wrap">
                    <?php if ($canMove): ?>
                      <select class="form-select" style="min-width:0;flex:1;font-size:12px;padding:6px 8px" onchange="moveTask(<?= (int)$t['id'] ?>, this.value)">
                        <option value="">Mover a…</option>
                        <?php foreach (['pendiente' => 'Pendiente', 'en_progreso' => 'En progreso', 'en_revision' => 'En revisión', 'completada' => 'Completada'] as $sv => $sl): ?>
                          <?php if ($sv !== $status): ?><option value="<?= $sv ?>"><?= $sl ?></option><?php endif; ?>
                        <?php endforeach; ?>
                      </select>
                      <button type="button" class="btn btn-ghost btn-small" title="Editar" onclick="openEditTask(<?= (int)$t['id'] ?>)"><i data-lucide="pencil"></i></button>
                    <?php endif; ?>
                    <?php if ($canDel): ?>
                      <button type="button" class="btn btn-ghost btn-small" title="Eliminar" onclick="deleteTask(<?= (int)$t['id'] ?>)"><i data-lucide="trash-2"></i></button>
                    <?php endif; ?>
                  </div>
                <?php endif; ?>
                <?php if ($isMine || can('tareas.editar')): ?>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>

      <div class="modal-overlay" id="taskModal">
        <div class="modal work-assignment-modal">
          <div class="modal-header">
            <h2>Nueva tarea</h2>
            <button class="modal-close" onclick="closeModal('taskModal')"><i data-lucide="x"></i></button>
          </div>
          <form class="modal-body work-assignment-form" method="post" action="actions/tasks.php">
        <?= csrf_field() ?>
<p class="work-form-intro">1. Elige a quién se asigna. 2. Escribe la tarea y su plazo. Los detalles adicionales son opcionales.</p>
<div class="work-form-context"><?php assignment_recipient_field(); ?></div>
            <div class="form-group">
              <label>Título de la tarea</label>
              <input type="text" name="title" class="form-input" placeholder="Ej: Revisión de procesos" required>
            </div>
            <div class="form-row">
              <div class="form-group">
                <label>Fecha límite</label>
                <input type="date" name="due_date" class="form-input">
              </div>
              <div class="form-group">
                <label>Prioridad</label>
                <select name="priority" class="form-select">
                  <option value="alta">Alta</option>
                  <option value="media" selected>Media</option>
                  <option value="baja">Baja</option>
                </select>
              </div>
            </div>
            <details class="work-advanced-fields"><summary>Más detalles (opcional)</summary>
            <div class="form-group">
              <label>Descripción</label>
              <textarea name="description" class="form-input" rows="3" placeholder="Describe la tarea..."></textarea>
            </div>
            <div class="form-row">
              <div class="form-group">
                <label>Objetivo relacionado</label>
                <select name="objective_id" class="form-select">
                  <option value="">Ninguno</option>
                  <?php foreach ($objectives as $ob): ?>
                    <option value="<?= (int)$ob['id'] ?>" data-work-text><?= e($ob['title']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <div class="form-group">
              <label>Criterios de aceptación</label>
              <textarea name="acceptance_criteria" class="form-input" rows="2" placeholder="Qué se considera una entrega aceptable (texto libre)..."></textarea>
            </div>
            <div class="form-group">
              <label>Evidencia esperada</label>
              <textarea name="evidence_notes" class="form-input" rows="2" placeholder="Archivos, enlaces, pruebas o documentación que el empleado debe adjuntar..."></textarea>
            </div>
            <div class="form-group">
              <label>Requisitos verificables</label>
              <small class="text-muted">El empleado los consulta antes de entregar y el revisor los verifica uno a uno. Marca como <b>indispensable</b> los que, si faltan, impiden aprobar.</small>
              <div id="newReqList"></div>
              <button type="button" class="btn btn-ghost btn-small" style="margin-top:8px" onclick="addRequirementRow('newReqList')"><i data-lucide="plus"></i> Añadir requisito</button>
            </div>
            </details>
            <input type="hidden" name="status" value="pendiente">
            <div class="modal-footer">
              <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('taskModal')">Cancelar</button>
              <button type="submit" class="btn btn-primary btn-small">Crear tarea</button>
            </div>
          </form>
        </div>
      </div>
<!-- Modal: solicitar reapertura de una tarea vencida -->
      <div class="modal-overlay" id="taskReaperturaModal">
        <div class="modal">
          <div class="modal-header">
            <h2>Solicitar reapertura</h2>
            <button class="modal-close" onclick="closeModal('taskReaperturaModal')"><i data-lucide="x"></i></button>
          </div>
          <div class="modal-body">
            <form method="post" action="actions/task_reapertura.php">
              <?= csrf_field() ?>
<input type="hidden" name="action" value="solicitar">
              <input type="hidden" name="task_id" id="reapTaskId" value="">
              <p style="color:#64748b;font-size:13px;margin:0 0 8px">Esta tarea está vencida. Explica a tu superior por qué necesitas otra oportunidad para completarla:</p>
              <textarea name="reason" id="reapReason" rows="3" style="width:100%;padding:10px;border:1px solid #e2e8f0;border-radius:10px;font-size:13px" required placeholder="Ej: No pude terminar por falta de información, solicito un plazo adicional..."></textarea>
              <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:14px">
                <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('taskReaperturaModal')">Cancelar</button>
                <button class="btn btn-primary btn-small">Enviar solicitud</button>
              </div>
            </form>
          </div>
        </div>
      </div>
      <!-- Modal subir entrega desde una tarea asignada -->
      <div class="modal-overlay" id="taskUploadModal">
        <div class="modal">
          <div class="modal-header">
            <h2>Entregar tarea</h2>
            <button class="modal-close" onclick="closeModal('taskUploadModal')"><i data-lucide="x"></i></button>
          </div>
          <form class="modal-body" method="post" action="actions/deliverables.php" enctype="multipart/form-data">
            <?= csrf_field() ?>
<input type="hidden" name="action" value="submit_task">
            <input type="hidden" name="task_id" id="taskUploadTaskId" value="">
            <p class="text-muted" style="margin-top:0">Sube el archivo que evidencia el trabajo terminado de esta tarea.</p>
            <div class="form-group">
              <label>Archivo (PDF, Word, Excel, imagen o ZIP)</label>
              <input type="file" name="archive" class="form-input" required
                     accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.png,.jpg,.jpeg,.gif,.webp,.zip">
              <small class="text-muted">Tamaño máximo: 20 MB.</small>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('taskUploadModal')">Cancelar</button>
              <button type="submit" class="btn btn-primary btn-small"><i data-lucide="upload"></i> Enviar entrega</button>
            </div>
          </form>
        </div>
      </div>
      <!-- Modal: solicitar conversación con el superior de una tarea (otra área) -->
      <div class="modal-overlay" id="taskReasonModal">
        <div class="modal">
          <div class="modal-header">
            <h2>Solicitud de conversación</h2>
            <button class="modal-close" onclick="closeModal('taskReasonModal')"><i data-lucide="x"></i></button>
          </div>
          <div class="modal-body">
            <form method="post" action="actions/conversations.php">
              <?= csrf_field() ?>
<input type="hidden" name="action" value="open">
              <input type="hidden" name="user_id" id="taskReasonUserId" value="">
              <input type="hidden" name="task_id" id="taskReasonTaskId" value="">
              <input type="hidden" name="return_to" value="tasks.php">
              <p style="color:#64748b;font-size:13px;margin:0 0 8px">Para hablar con <strong id="taskReasonUserName">...</strong>, indica el motivo:</p>
              <textarea name="reason" id="taskReasonText" rows="3" style="width:100%;padding:10px;border:1px solid #e2e8f0;border-radius:10px;font-size:13px" required></textarea>
              <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:14px">
                <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('taskReasonModal')">Cancelar</button>
                <button class="btn btn-primary btn-small">Enviar solicitud</button>
              </div>
            </form>
          </div>
        </div>
      </div>
      <!-- Modal: detalle de la tarea -->
      <div class="modal-overlay" id="taskDetailModal">
        <div class="modal">
          <div class="modal-header">
            <h2 id="tdTitle" data-work-text>Tarea</h2>
            <button class="modal-close" onclick="closeModal('taskDetailModal')"><i data-lucide="x"></i></button>
          </div>
          <div class="modal-body" id="tdBody"></div>
          <div class="modal-footer">
            <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('taskDetailModal')">Cerrar</button>
          </div>
        </div>
      </div>

      <!-- Modal: editar tarea -->
      <div class="modal-overlay" id="taskEditModal">
        <div class="modal work-assignment-modal">
          <div class="modal-header">
            <h2>Editar tarea</h2>
            <button class="modal-close" onclick="closeModal('taskEditModal')"><i data-lucide="x"></i></button>
          </div>
          <form class="modal-body work-assignment-form" method="post" action="actions/tasks.php" onsubmit="return validateTaskEdit()">
            <?= csrf_field() ?>
<p class="work-form-intro">Define el resultado esperado, el responsable y el plazo. Los campos se guardan juntos al confirmar.</p>
<div class="work-form-context"><?php assignment_select_field(); ?><small>Selecciona el área y la asignación que corresponden al responsable.</small></div>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="editTaskId" value="">
            <div class="form-group">
              <label>Título de la tarea</label>
              <input type="text" name="title" id="editTitle" class="form-input" required>
            </div>
            <div class="form-group">
              <label>Descripción</label>
              <textarea name="description" id="editDescription" class="form-input" rows="3"></textarea>
            </div>
            <div class="form-row">
              <div class="form-group">
                <label>Asignar a</label>
                <select name="assignee_id" id="editAssignee" class="form-select">
                  <option value="">Sin asignar</option>
                  <?php foreach ($employees as $emp): ?>
                    <option value="<?= (int)$emp['id'] ?>" data-supervisor-name="<?= e($directSupervisors[(int)$emp['id']]['name'] ?? '') ?>"><?= e($emp['name']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="form-group">
                <label>Prioridad</label>
                <select name="priority" id="editPriority" class="form-select">
                  <option value="alta">Alta</option>
                  <option value="media">Media</option>
                  <option value="baja">Baja</option>
                </select>
              </div>
            </div>
            <div class="form-row">
              <div class="form-group">
                <label>Fecha límite</label>
                <input type="date" name="due_date" id="editDue" class="form-input">
              </div>
              <div class="form-group">
                <label>Objetivo relacionado</label>
                <select name="objective_id" id="editObjective" class="form-select">
                  <option value="">Ninguno</option>
                  <?php foreach ($objectives as $ob): ?>
                    <option value="<?= (int)$ob['id'] ?>" data-work-text><?= e($ob['title']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <div class="form-group">
              <label>Criterios de aceptación</label>
              <textarea name="acceptance_criteria" id="editAcceptance" class="form-input" rows="2"></textarea>
            </div>
            <div class="form-group">
              <label>Evidencia esperada</label>
              <textarea name="evidence_notes" id="editEvidence" class="form-input" rows="2"></textarea>
            </div>
            <div class="form-group">
              <label>Requisitos verificables</label>
              <small class="text-muted">Al cambiar el alcance o la fecha se registra quién cambió y por qué.</small>
              <div id="editReqList"></div>
              <button type="button" class="btn btn-ghost btn-small" style="margin-top:8px" onclick="addRequirementRow('editReqList')"><i data-lucide="plus"></i> Añadir requisito</button>
            </div>
            <div class="form-group" id="editScopeReasonBlock" style="display:none">
              <label>Motivo del cambio de alcance o fecha</label>
              <textarea name="scope_reason" id="editScopeReason" class="form-input" rows="2" placeholder="Ej: SeQedó sin información del cliente, se extiende el plazo..."></textarea>
              <small class="text-muted">Obligatorio si cambian los requisitos, los criterios o la fecha límite.</small>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('taskEditModal')">Cancelar</button>
              <button type="submit" class="btn btn-primary btn-small">Guardar cambios</button>
            </div>
          </form>
        </div>
      </div>

      <script>
        // Datos de las tareas visibles para llenar detalle/edición sin recargar.
        window.__TASKS__ = <?= json_encode($tasks, JSON_UNESCAPED_UNICODE) ?>;
        window.__TASK_REQS__ = <?= json_encode($reqByTask, JSON_UNESCAPED_UNICODE) ?>;
        window.__TASK_SCOPE__ = <?= json_encode($scopeByTask, JSON_UNESCAPED_UNICODE) ?>;
        var __PRIORITY_LABEL__ = { alta: 'Alta', media: 'Media', baja: 'Baja' };
        var __STATUS_LABEL__ = { pendiente: 'Pendiente', en_progreso: 'En progreso', en_revision: 'En revisión', completada: 'Completada' };
        var __CLASS_LABEL__ = <?= json_encode([
            'excelente'       => deliverable_classification_label('excelente'),
            'muy_bueno'       => deliverable_classification_label('muy_bueno'),
            'cumple'          => deliverable_classification_label('cumple'),
            'requiere_mejora' => deliverable_classification_label('requiere_mejora'),
        ], JSON_UNESCAPED_UNICODE) ?>;
        window.__CLASS_LABEL__ = __CLASS_LABEL__;

        /** Nota de la entrega ligada a la tarea (nota ponderada + clasificación). */
        function deliveryNoteText(t) {
          var approved = t.delivery_status === 'aprobado' || t.delivery_status === 'completada';
          if (t.delivery_score === null || t.delivery_score === undefined || t.delivery_score === '') {
            return approved ? 'Aprobación anterior sin calificación' : '—';
          }
          var s = parseFloat(t.delivery_score);
          var lbl = __CLASS_LABEL__[t.delivery_classification] || '';
          return s.toFixed(1).replace('.', ',') + ' / 100' + (lbl ? ' · ' + lbl : '');
        }
        window.taskDeliveryNote = deliveryNoteText;

        function taskById(id) {
          var t = (window.__TASKS__ || []).filter(function (x) { return parseInt(x.id, 10) === parseInt(id, 10); });
          return t.length ? t[0] : null;
        }

        function showTaskDetail(id) {
          var t = taskById(id);
          if (!t) return;
          document.getElementById('tdTitle').innerText = t.title || 'Tarea';
          var html = '';
          if (t.description) html += '<p data-work-text style="white-space:pre-line;color:#334155">' + esc(t.description) + '</p>';
          html += '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:6px">';
          html += '<div><small class="text-muted">Asignado a</small><div><strong>' + (t.assignee_name ? esc(t.assignee_name) : '—') + '</strong></div></div>';
          html += '<div><small class="text-muted">Estado</small><div><strong>' + (__STATUS_LABEL__[t.status] || t.status) + '</strong></div></div>';
          html += '<div><small class="text-muted">Prioridad</small><div><strong>' + (__PRIORITY_LABEL__[t.priority] || t.priority) + '</strong></div></div>';
          html += '<div><small class="text-muted">Fecha límite</small><div><strong>' + (t.due_date ? esc(t.due_date) : '—') + '</strong></div></div>';
          if (t.objective_title) html += '<div style="grid-column:1/-1"><small class="text-muted">Objetivo</small><div><strong>' + esc(t.objective_title) + '</strong></div></div>';
          html += '</div>';
          if (t.acceptance_criteria) {
            html += '<div style="margin-top:12px"><small class="text-muted">Criterios de aceptación</small>'
              + '<div data-work-text style="white-space:pre-line;color:#334155">' + esc(t.acceptance_criteria) + '</div></div>';
          }
          if (t.evidence_notes) {
            html += '<div style="margin-top:12px"><small class="text-muted">Evidencia esperada</small>'
              + '<div data-work-text style="white-space:pre-line;color:#334155">' + esc(t.evidence_notes) + '</div></div>';
          }
          var reqs = (window.__TASK_REQS__ || {})[t.id] || [];
          html += '<div style="margin-top:12px"><small class="text-muted">Requisitos de aceptación (' + reqs.length + ')</small>';
          if (!reqs.length) {
            html += '<div class="text-muted" style="font-size:13px">Esta tarea no define requisitos verificables.</div>';
          } else {
            html += '<ul style="margin:6px 0 0;padding-left:18px">';
            for (var i = 0; i < reqs.length; i++) {
              html += '<li style="font-size:13px;color:#334155">'
                + (reqs[i].is_required ? '<span class="badge badge-warning">Indispensable</span> ' : '')
                + esc(reqs[i].label)
                + (reqs[i].description ? '<br><small class="text-muted">' + esc(reqs[i].description) + '</small>' : '')
                + (reqs[i].evidence_expected ? '<br><small class="text-muted">Evidencia: ' + esc(reqs[i].evidence_expected) + '</small>' : '')
                + '</li>';
            }
            html += '</ul>';
          }
          html += '</div>';
          var changes = (window.__TASK_SCOPE__ || {})[t.id] || [];
          if (changes.length) {
            html += '<div style="margin-top:12px"><small class="text-muted">Cambios de alcance y fecha</small><ul style="margin:6px 0 0;padding-left:18px">';
            for (var j = 0; j < changes.length; j++) {
              var c = changes[j];
              html += '<li style="font-size:12px;color:#475569">' + esc(c.label) + ': ' + esc(c.old_value || '—') + ' → ' + esc(c.new_value || '—')
                + (c.reason ? ' · "' + esc(c.reason) + '"' : '') + ' · ' + esc(c.created_at) + '</li>';
            }
            html += '</ul></div>';
          }
          var nota = deliveryNoteText(t);
          if (nota && nota !== '—') {
            html += '<div style="margin-top:12px"><small class="text-muted">Nota de la entrega</small><div><strong>' + esc(nota) + '</strong></div></div>';
          }
          document.getElementById('tdBody').innerHTML = html;
          openModal('taskDetailModal');
        }

        /** Añade una fila de requisito editable al contenedor indicado. */
        var reqRowIndex = {};
        function addRequirementRow(containerId, data) {
          var c = document.getElementById(containerId);
          if (!c) return;
          var d = data || {};
          // Índice explícito por fila: los checkboxes desmarcados no se envían,
          // así que los arrays deben ir direccionados por clave, no por posición.
          if (typeof reqRowIndex[containerId] !== 'number') reqRowIndex[containerId] = 0;
          var i = reqRowIndex[containerId]++;
          var row = document.createElement('div');
          row.className = 'review-requirement';
          row.style.cssText = 'padding:10px 12px;border:1px solid #e2e8f0;border-radius:10px;margin-bottom:8px';
          row.innerHTML =
            '<input type="hidden" name="req_id[' + i + ']" value="' + esc(d.id || '') + '">'
            + '<input type="text" name="req_label[' + i + ']" class="form-input" placeholder="Requisito (ej: Informe con anexos firmado)" value="' + esc(d.label || '') + '">'
            + '<input type="text" name="req_desc[' + i + ']" class="form-input" style="margin-top:6px" placeholder="Detalle o criterio de verificación" value="' + esc(d.description || '') + '">'
            + '<input type="text" name="req_evidence[' + i + ']" class="form-input" style="margin-top:6px" placeholder="Evidencia esperada (opcional)" value="' + esc(d.evidence_expected || '') + '">'
            + '<label style="display:flex;gap:6px;align-items:center;margin-top:6px;font-size:13px;color:#334155">'
            + '<input type="checkbox" name="req_required[' + i + ']" value="1"' + (d.is_required ? ' checked' : '') + '> Indispensable (sin esto no se puede aprobar)'
            + '</label>';
          c.appendChild(row);
          if (window.lucide && window.lucide.createIcons) { try { window.lucide.createIcons(); } catch (e) {} }
        }
        window.taskAddRequirementRow = addRequirementRow;

        function renderRequirementList(containerId, list) {
          var c = document.getElementById(containerId);
          if (!c) return;
          reqRowIndex[containerId] = 0;
          c.innerHTML = '';
          for (var i = 0; i < list.length; i++) addRequirementRow(containerId, list[i]);
        }

        function openEditTask(id) {
          var t = taskById(id);
          if (!t) return;
          document.getElementById('editTaskId').value = id;
          document.getElementById('editTitle').value = t.title || '';
          document.getElementById('editDescription').value = t.description || '';
          document.getElementById('editAssignee').value = t.assignee_id || '';
          document.querySelector('#taskEditModal select[name="assignment_id"]').value = t.assignment_id || '0';
          document.getElementById('editPriority').value = t.priority || 'media';
          document.getElementById('editDue').value = t.due_date || '';
          document.getElementById('editObjective').value = t.objective_id || '';
          document.getElementById('editAcceptance').value = t.acceptance_criteria || '';
          document.getElementById('editEvidence').value = t.evidence_notes || '';
          document.getElementById('editScopeReason').value = '';
          document.getElementById('editScopeReasonBlock').style.display = 'none';
          renderRequirementList('editReqList', (window.__TASK_REQS__ || {})[id] || []);
          window.pmLocalizeEditor?.('task');
          openModal('taskEditModal');
        }

        document.querySelector('#taskEditModal select[name="assignment_id"]').addEventListener('change', function () {
          const employeeId = this.selectedOptions[0]?.dataset.employeeId;
          if (employeeId) document.getElementById('editAssignee').value = employeeId;
        });
        document.getElementById('editAssignee').addEventListener('change', function () {
          const context = document.querySelector('#taskEditModal select[name="assignment_id"]');
          if (context.selectedOptions[0]?.dataset.employeeId !== this.value) context.value = '0';
        });

        /**
         * Al editar, si cambian alcance/fecha/requisitos exige el motivo.
         * Compara contra el estado original de la tarea al abrir el modal.
         */
        function validateTaskEdit() {
          var id = document.getElementById('editTaskId').value;
          var t = taskById(id);
          if (!t) return true;
          var changed =
            (document.getElementById('editDue').value || '') !== (t.due_date || '') ||
            (window.pmEditorValue?.(document.getElementById('editAcceptance')) ?? document.getElementById('editAcceptance').value).trim() !== (t.acceptance_criteria || '') ||
            (document.getElementById('editEvidence').value || '').trim() !== (t.evidence_notes || '');
          var orig = (window.__TASK_REQS__ || {})[id] || [];
          var origSig = orig.map(function (r) { return r.label + '~' + (r.is_required ? '1' : '0'); }).join('|');
          var curSig = [];
          var lists = document.querySelectorAll('#editReqList input[name="req_label[]"]');
          for (var i = 0; i < lists.length; i++) {
            var v = lists[i].value.trim();
            if (!v) continue;
            var box = lists[i].closest('.review-requirement');
            var chk = box ? box.querySelector('input[type="checkbox"]') : null;
            curSig.push(v + '~' + (chk && chk.checked ? '1' : '0'));
          }
          if (curSig.join('|') !== origSig) changed = true;
          var block = document.getElementById('editScopeReasonBlock');
          if (block) block.style.display = changed ? '' : 'none';
          if (changed && document.getElementById('editScopeReason').value.trim() === '') {
            alert('Estás cambiando el alcance o la fecha de la tarea: indica el motivo del cambio.');
            return false;
          }
          return true;
        }
        window.taskValidateEdit = validateTaskEdit;

        function moveTask(id, status) {
          if (!status) return;
          if (!confirm('¿Mover esta tarea a "' + (__STATUS_LABEL__[status] || status) + '"?')) return;
          var f = document.createElement('form');
          f.method = 'post'; f.action = 'actions/tasks.php';
          f.innerHTML = '<input type="hidden" name="action" value="set_status">'
            + '<input type="hidden" name="id" value="' + id + '">'
            + '<input type="hidden" name="status" value="' + status + '">'
            + '<input type="hidden" name="csrf_token" value="' + window.CSRF_TOKEN + '">';
          document.body.appendChild(f); f.submit();
        }

        function deleteTask(id) {
          if (!confirm('¿Eliminar esta tarea definitivamente?')) return;
          var f = document.createElement('form');
          f.method = 'post'; f.action = 'actions/tasks.php';
          f.innerHTML = '<input type="hidden" name="action" value="delete">'
            + '<input type="hidden" name="id" value="' + id + '">'
            + '<input type="hidden" name="csrf_token" value="' + window.CSRF_TOKEN + '">';
          document.body.appendChild(f); f.submit();
        }

        function openTaskReasonModal(userId, userName, taskId) {
          document.getElementById('taskReasonUserId').value = userId;
          document.getElementById('taskReasonTaskId').value = taskId;
          document.getElementById('taskReasonUserName').innerText = userName;
          openModal('taskReasonModal');
        }

        function openReaperturaModal(taskId) {
          document.getElementById('reapTaskId').value = taskId;
          document.getElementById('reapReason').value = '';
          openModal('taskReaperturaModal');
        }
        window.taskOpenReapertura = openReaperturaModal;
        window.openReaperturaModal = openReaperturaModal;

        function esc(s) {
          var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML;
        }

        // Exponer funciones/estado al ámbito global para los onclick inline,
        // que se evalúan en window (el script de esta página se inyecta vía SPA).
        window.__STATUS_LABEL__ = __STATUS_LABEL__;
        window.__PRIORITY_LABEL__ = __PRIORITY_LABEL__;
        window.taskById = taskById;
        window.taskShowDetail = showTaskDetail;
        window.taskOpenEdit = openEditTask;
        window.taskMove = moveTask;
        window.taskDelete = deleteTask;
        window.taskOpenReason = openTaskReasonModal;
        window.taskEsc = esc;

        // Alias con los nombres que usan los onclick inline actuales.
        window.showTaskDetail = showTaskDetail;
        window.openEditTask = openEditTask;
        window.moveTask = moveTask;
        window.deleteTask = deleteTask;
        window.openTaskReasonModal = openTaskReasonModal;
        window.esc = esc;
      </script>
<?php require_once __DIR__ . '/partials/footer.php'; ?>

