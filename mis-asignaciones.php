<?php
/**
 * Mis Asignaciones - Vista personal del empleado.
 * Entregables por subir, tareas asignadas, objetivos responsabilidad.
 * Cada uno con subida de archivo y chat con superior/revisor.
 */
require_once __DIR__ . '/includes/boot.php';
require_once __DIR__ . '/includes/branding.php';
require_login();
require_once __DIR__ . '/includes/work_progress.php';
$personalProgress = [];
if (Database::tableExists('work_progress')) {
    foreach (Database::query('SELECT resource_type,resource_id,progress FROM work_progress WHERE company_id=? AND employee_id=?', [current_company_id(),my_employee_id()]) as $entry) {
        $personalProgress[$entry['resource_type'] . ':' . $entry['resource_id']] = $entry['progress'];
    }
}

$user = $GLOBALS['current_user'];
$companyId = current_company_id();
$myId = (int)$user['id'];
$myEmpId = my_employee_id();

if (!$myEmpId) {
    set_flash('error', 'No tienes un registro de empleado vinculado.');
    redirect('dashboard.php');
}

// Migración idempotente: asegura columnas de nota/clasificación e historial.
deliverables_ensure_review_schema();

// Iconos que esta página usa antes de sidebar (sidebar los sobreescribe)
$ICON_UPLOAD_RAW  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>';
$ICON_CHAT_RAW    = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3.5c-4.5 0-8 3-8 6.8 0 2 1.1 3.8 2.8 5l-.8 3.2 3.4-1.7c.8.2 1.7.4 2.6.4 4.5 0 8-2.9 8-6.9S16.5 3.5 12 3.5z"/><circle cx="8.5" cy="10" r="1" fill="currentColor" stroke="none"/><circle cx="12" cy="10" r="1" fill="currentColor" stroke="none"/><circle cx="15.5" cy="10" r="1" fill="currentColor" stroke="none"/></svg>';
$ICON_CHECK_RAW   = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5 6 8l4-5"/><rect x="12" y="3.5" width="8.5" height="2.5" rx="1.2"/><path d="M4 12l2 2.5 4-5"/><rect x="12" y="10.7" width="8.5" height="2.5" rx="1.2"/><path d="M4 18.5 6 21l4-5"/><rect x="12" y="18" width="8.5" height="2.5" rx="1.2"/></svg>';
$ICON_TARGET_RAW  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5.3"/><circle cx="12" cy="12" r="1.6" fill="currentColor" stroke="none"/></svg>';
$ICON_PACKAGE_RAW = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3.5 4.5 7v7c0 3.5 3.2 6.3 7.5 6.2 4.3 0 7.5-2.7 7.5-6.2V7z"/><path d="M3.8 8 12 12l8.2-4"/><path d="M12 12v8.5"/></svg>';
$ICON_CLOCK_RAW   = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/></svg>';

// Superior por defecto (si no hay reviewer o creator)
$topSup = Database::row(
    "SELECT u.id AS sup_user_id, u.name AS sup_name
     FROM employees e JOIN users u ON u.id = e.user_id
     LEFT JOIN roles r ON r.id = u.role_id
     WHERE e.company_id = ?
     ORDER BY r.level DESC, e.id ASC LIMIT 1",
    [$companyId]
);
$topSupUid = (int)($topSup['sup_user_id'] ?? 0);
$topSupName = $topSup['sup_name'] ?? 'Superior';

// ---- Entregables asignados a mí ----
$deliverables = Database::query(
    "SELECT d.*, t.title AS task_title, o.title AS obj_title,
            re.user_id AS reviewer_user_id, ru.name AS reviewer_name
     FROM deliverables d
     LEFT JOIN tasks t ON t.id = d.task_id
     LEFT JOIN objectives o ON o.id = d.objective_id
     LEFT JOIN employees re ON re.id = d.reviewer_id
     LEFT JOIN users ru ON ru.id = re.user_id
     WHERE d.company_id = ? AND d.employee_id = ?
     ORDER BY FIELD(d.status,'pendiente','rechazado','entregado','aprobado','completada'),
              d.due_date IS NULL, d.due_date ASC, d.id DESC",
    [$companyId, $myEmpId]
);

// ---- Tareas asignadas a mí ----
$tasks = Database::query(
    "SELECT t.*, o.title AS obj_title,
            ucr.id AS creator_user_id, ucr.name AS creator_name,
            (SELECT del.status FROM deliverables del
             WHERE del.task_id = t.id AND del.employee_id = t.assignee_id
             ORDER BY del.id DESC LIMIT 1) AS delivery_status,
            (SELECT del.id FROM deliverables del
             WHERE del.task_id = t.id AND del.employee_id = t.assignee_id
             ORDER BY del.id DESC LIMIT 1) AS delivery_id,
            (SELECT del.final_score FROM deliverables del
             WHERE del.task_id = t.id AND del.employee_id = t.assignee_id
             ORDER BY del.id DESC LIMIT 1) AS delivery_score,
            (SELECT del.classification FROM deliverables del
             WHERE del.task_id = t.id AND del.employee_id = t.assignee_id
             ORDER BY del.id DESC LIMIT 1) AS delivery_classification
     FROM tasks t
     LEFT JOIN objectives o ON o.id = t.objective_id
     LEFT JOIN employees ecr ON ecr.id = t.created_by
     LEFT JOIN users ucr ON ucr.id = ecr.user_id
     WHERE t.company_id = ? AND t.assignee_id = ?
     ORDER BY FIELD(t.status,'pendiente','en_progreso','en_revision','completada'),
              (t.status <> 'completada' AND t.priority = 'alta') DESC,
              t.due_date IS NULL, t.due_date ASC, t.id DESC",
    [$companyId, $myEmpId]
);

// ---- Requisitos de aceptación de mis tareas (los consulto antes de entregar) ----
task_eval_ensure_schema();
$myReqByTask = [];
$myTaskIds = array_map(fn($t) => (int)$t['id'], $tasks);
$myDelTaskIds = array_values(array_filter(array_map(fn($d) => (int)($d['task_id'] ?? 0), $deliverables)));
$allReqTaskIds = array_values(array_unique(array_merge($myTaskIds, $myDelTaskIds)));
if ($allReqTaskIds) {
    $inIds = implode(',', array_map('intval', $allReqTaskIds));
    $rrows = Database::query(
        "SELECT id, task_id, label, description, is_required, evidence_expected
         FROM task_requirements
         WHERE company_id = ? AND task_id IN ($inIds) AND label NOT LIKE '[retirado]%'
         ORDER BY task_id, sort_order, id",
        [$companyId]
    ) ?: [];
    foreach ($rrows as $r) $myReqByTask[(int)$r['task_id']][] = $r;
}

// ---- Objetivos donde soy responsable ----
$objectives = Database::query(
    "SELECT o.*, d.name AS dept_name,
     (SELECT dl.status FROM deliverables dl WHERE dl.company_id=o.company_id AND dl.objective_id=o.id AND dl.employee_id=o.responsible_id ORDER BY dl.id DESC LIMIT 1) AS delivery_status
     FROM objectives o
     LEFT JOIN departments d ON d.id = o.department_id
     WHERE o.company_id = ? AND o.responsible_id = ?
     ORDER BY FIELD(o.status,'pendiente','en_curso','en_riesgo','completado'),
              o.due_date IS NULL, o.due_date ASC, o.id DESC",
    [$companyId, $myEmpId]
);

// ---- Stats ----
$workView = in_array($_GET['view'] ?? '', ['pending','review','done','all'], true) ? $_GET['view'] : 'pending';
$workFilter = function ($row, $delivery = false) use ($workView) {
    $status = $delivery ? $row['status'] : ($row['delivery_status'] ?? '');
    $done = in_array($row['status'], ['completada','completado','aprobado'], true) || in_array($status,['aprobado','completada'],true);
    $review = !$done && ($status === 'entregado' || $row['status'] === 'en_revision');
    return $workView === 'all' || ($workView === 'done' && $done) || ($workView === 'review' && $review) || ($workView === 'pending' && !$done && !$review);
};
$tasks = array_values(array_filter($tasks, fn($row) => $workFilter($row)));
$objectives = array_values(array_filter($objectives, fn($row) => $workFilter($row)));
$deliverables = array_values(array_filter($deliverables, fn($row) => $workFilter($row, true)));
$pendingDeliverables = 0;
$inReviewDeliverables = 0;
$approvedDeliverables = 0;
foreach ($deliverables as $d) {
    if (in_array($d['status'], ['pendiente','rechazado'], true)) $pendingDeliverables++;
    elseif ($d['status'] === 'entregado') $inReviewDeliverables++;
    elseif (in_array($d['status'], ['aprobado','completada'], true)) $approvedDeliverables++;
}

$pendingTasks = 0;
$completedTasks = 0;
foreach ($tasks as $t) {
    if ($t['status'] === 'completada') $completedTasks++;
    else $pendingTasks++;
}

$pendingObjectives = 0;
$completedObjectives = 0;
foreach ($objectives as $o) {
    if ($o['status'] === 'completado') $completedObjectives++;
    else $pendingObjectives++;
}

// Helper: genera botón de chat para una asignación
// $otherUserId: user_id del otro; $ctx: contexto (task_id, deliverable_id, objective_id); $returnTo: redirección
function chatButton($otherUserId, $otherName, $ctx, $returnTo, $rawIcons) {
    global $myId;
    if (!$otherUserId || (int)$otherUserId === (int)$myId) return '';
    $mode = conversation_mode_with((int)$otherUserId);
    if ($mode === 'blocked') return '';
    if ($mode === 'self') return '';
    if ($mode === 'reason') {
        $safeName = htmlspecialchars($otherName, ENT_QUOTES, 'UTF-8');
        $safeReturn = htmlspecialchars($returnTo, ENT_QUOTES, 'UTF-8');
        return '<button type="button" class="btn btn-ghost btn-small js-open-reason"
                    data-uid="' . (int)$otherUserId . '"
                    data-name="' . $safeName . '"
                    data-task="' . ((int)($ctx['task_id'] ?? 0)) . '"
                    data-deliverable="' . ((int)($ctx['deliverable_id'] ?? 0)) . '"
                    data-objective="' . ((int)($ctx['objective_id'] ?? 0)) . '"
                    data-return="' . $safeReturn . '"
                    style="text-decoration:none">' . $rawIcons['chat'] . ' <span data-pm-key="work.chat">' . e(pm_text('work.chat')) . '</span></button>';
    }
    $href = conv_open_href($otherUserId, (int)($ctx['task_id'] ?? 0), (int)($ctx['deliverable_id'] ?? 0), (int)($ctx['objective_id'] ?? 0));
    return '<a class="btn btn-ghost btn-small" style="text-decoration:none" href="' . e($href) . '">' . $rawIcons['chat'] . ' <span data-pm-key="work.chat">' . e(pm_text('work.chat')) . '</span></a>';
}

$rawIcons = ['upload' => $ICON_UPLOAD_RAW, 'chat' => $ICON_CHAT_RAW];

$active_page = 'mis_asignaciones';
$page_title = 'Mis Asignaciones';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="assignments-workspace">
      <div class="page-header">
        <div>
          <span class="profile-eyebrow">MI TRABAJO</span><h1>Mis Asignaciones</h1>
          <p class="page-subtitle">Consulta los detalles de tu trabajo y usa Entregar o Subir entrega para enviar el archivo al revisor.</p>
        </div>
      </div>

      <?php if ($f = flash('success')): ?>
        <div style="margin-bottom:16px;background:#dcfce7;color:#16a34a;border-radius:10px;padding:12px"><?= e($f) ?></div>
      <?php endif; ?>
      <?php if ($err = flash('error')): ?>
        <div style="margin-bottom:16px;background:#fee2e2;color:#dc2626;border-radius:10px;padding:12px"><?= e($err) ?></div>
      <?php endif; ?>

      <form data-live-filter class="work-view-filter" method="get">
        <div><label for="work-view">Mostrar trabajo</label><p>Lo entregado pasa a En revisión. Si se devuelve, vuelve a Pendientes.</p></div>
        <select id="work-view" name="view" class="form-select">
          <?php foreach (['pending'=>'Pendientes y por corregir','review'=>'En revisión','done'=>'Aprobados / finalizados','all'=>'Todo el historial'] as $key=>$label): ?><option value="<?= $key ?>" <?= $workView===$key?'selected':'' ?>><?= $label ?></option><?php endforeach; ?>
        </select><button class="btn btn-primary btn-small" type="submit">Aplicar filtro</button>
      </form>
      <div class="stats-cards stats-cards-sm" style="margin-bottom:24px">
        <div class="stat-card">
          <div class="stat-icon orange"><?= $ICON_PACKAGE_RAW ?></div>
          <div class="stat-info">
            <span class="stat-value"><?= $pendingDeliverables ?></span>
            <span class="stat-label">Entregables por subir</span>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon blue"><?= $ICON_CLOCK_RAW ?></div>
          <div class="stat-info">
            <span class="stat-value"><?= $inReviewDeliverables ?></span>
            <span class="stat-label">En revisión</span>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon purple"><?= $ICON_CHECK_RAW ?></div>
          <div class="stat-info">
            <span class="stat-value"><?= $pendingTasks ?></span>
            <span class="stat-label">Tareas pendientes</span>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon green"><?= $ICON_TARGET_RAW ?></div>
          <div class="stat-info">
            <span class="stat-value"><?= $pendingObjectives ?></span>
            <span class="stat-label">Objetivos en curso</span>
          </div>
        </div>
      </div>

      <nav class="assignment-shortcuts" aria-label="Secciones de mis asignaciones">
        <a href="#my-tasks"><i data-lucide="list-checks" aria-hidden="true"></i> Tareas <span><?= count($tasks) ?></span></a>
        <a href="#my-objectives"><i data-lucide="target" aria-hidden="true"></i> Objetivos <span><?= count($objectives) ?></span></a>
        <a href="#my-deliverables"><i data-lucide="package" aria-hidden="true"></i> Entregables <span><?= count($deliverables) ?></span></a>
      </nav>
      <!-- ============ TAREAS ============ -->
      <section class="assignment-section" id="my-tasks">
        <div class="card-header">
          <h3><?= $ICON_CHECK_RAW ?> Tareas asignadas</h3>
          <?php if ($pendingTasks > 0): ?>
            <span class="badge badge-info"><?= $pendingTasks ?> pendientes</span>
          <?php endif; ?>
        </div>
        <?php if (!$tasks): ?>
          <p style="color:#94a3b8;padding:16px 20px 8px">No hay tareas en esta vista. Cambia el filtro para consultar el historial.</p>
        <?php else: ?>
          <div class="assignment-cards">
            <?php foreach ($tasks as $t):
              $isOverdue = $t['status'] !== 'completada' && $t['due_date'] && $t['due_date'] < date('Y-m-d');
              $canUpload = $t['status'] !== 'completada' && in_array($t['delivery_status'] ?? '', ['', 'pendiente', 'rechazado'], true);
              $chatUid = (int)($t['creator_user_id'] ?: $topSupUid);
              $chatName = $t['creator_name'] ?: $topSupName;
            ?>
              <div class="assignment-work-card <?= $isOverdue ? 'is-overdue' : '' ?>">
                <div class="assignment-card-content">
                  <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                    <strong data-work-text style="font-size:14px"><?= e($t['title']) ?></strong>
                    <?= badge($t['status']) ?>
                    <span class="badge badge-<?= $t['priority'] === 'alta' ? 'warning' : ($t['priority'] === 'baja' ? 'secondary' : 'info') ?>"><?= ucfirst($t['priority']) ?></span>
                    <?php if ($isOverdue): ?><span class="badge badge-danger">Vencida</span><?php endif; ?>
                  </div>
                  <details class="assignment-detail">
                    <summary>Ver detalles de la tarea</summary>
                    <div><strong>Descripción</strong><p data-work-text><?= nl2br(e($t['description'] ?: 'No se añadió una descripción.')) ?></p>
                    <strong>Criterios de aceptación</strong><p data-work-text><?= nl2br(e($t['acceptance_criteria'] ?: 'No se indicaron criterios adicionales.')) ?></p>
                    <strong>Evidencia esperada</strong><p data-work-text><?= nl2br(e($t['evidence_notes'] ?: 'Adjunta el archivo que demuestra el trabajo realizado.')) ?></p></div>
                  </details>
                  <div style="font-size:12px;color:#64748b;margin-top:4px">
                    <?php if ($t['obj_title']): ?><span style="margin-right:10px">Objetivo: <?= e($t['obj_title']) ?></span><?php endif; ?>
                    <?php if ($t['due_date']): ?><span>Fecha límite: <strong><?= fecha($t['due_date'], 'd M Y') ?></strong></span><?php endif; ?>
                    <?php if ($t['delivery_status']): ?><span style="margin-left:10px">Entrega: <?= badge($t['delivery_status']) ?></span><?php endif; ?>
                    <?= deliverable_score_badge(['status' => $t['delivery_status'], 'final_score' => $t['delivery_score'], 'classification' => $t['delivery_classification']]) ?>
                    <?php if (!empty($myReqByTask[(int)$t['id']])): ?>
                      <button class="link-btn" onclick="openModal('taskReqModal<?= (int)$t['id'] ?>')">Ver requisitos</button>
                      <div class="modal-overlay" id="taskReqModal<?= (int)$t['id'] ?>">
                        <div class="modal">
                          <div class="modal-header">
                            <h2>Qué se espera de esta tarea</h2>
                            <button class="modal-close" onclick="closeModal('taskReqModal<?= (int)$t['id'] ?>')"><i data-lucide="x"></i></button>
                          </div>
                          <div class="modal-body">
                            <p data-work-text class="text-muted" style="margin-top:0"><?= e($t['title']) ?></p>
                            <?php if (!empty($t['acceptance_criteria'])): ?>
                              <div style="margin-bottom:10px"><small class="text-muted">Criterios de aceptación</small>
                                <div data-work-text style="white-space:pre-line;color:#334155"><?= e($t['acceptance_criteria']) ?></div></div>
                            <?php endif; ?>
                            <?php if (!empty($t['evidence_notes'])): ?>
                              <div style="margin-bottom:10px"><small class="text-muted">Evidencia esperada</small>
                                <div data-work-text style="white-space:pre-line;color:#334155"><?= e($t['evidence_notes']) ?></div></div>
                            <?php endif; ?>
                            <?php foreach ($myReqByTask[(int)$t['id']] as $_r): ?>
                              <div style="border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;margin-bottom:8px">
                                <div style="font-size:13px;font-weight:600;color:#334155">
                                  <?= e($_r['label']) ?>
                                  <?php if ((int)$_r['is_required'] === 1): ?><span class="badge badge-warning">Indispensable</span><?php endif; ?>
                                </div>
                                <?php if (!empty($_r['description'])): ?>
                                  <div data-work-text class="text-muted" style="font-size:12px"><?= e($_r['description']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($_r['evidence_expected'])): ?>
                                  <div class="text-muted" style="font-size:12px">Evidencia esperada: <?= e($_r['evidence_expected']) ?></div>
                                <?php endif; ?>
                              </div>
                            <?php endforeach; ?>
                          </div>
                        </div>
                      </div>
                    <?php elseif (!empty($t['acceptance_criteria']) || !empty($t['evidence_notes'])): ?>
                      <button class="link-btn" onclick="openModal('taskReqModal<?= (int)$t['id'] ?>')">Ver criterios</button>
                      <div class="modal-overlay" id="taskReqModal<?= (int)$t['id'] ?>">
                        <div class="modal">
                          <div class="modal-header">
                            <h2>Qué se espera de esta tarea</h2>
                            <button class="modal-close" onclick="closeModal('taskReqModal<?= (int)$t['id'] ?>')"><i data-lucide="x"></i></button>
                          </div>
                          <div class="modal-body">
                            <p data-work-text class="text-muted" style="margin-top:0"><?= e($t['title']) ?></p>
                            <?php if (!empty($t['acceptance_criteria'])): ?>
                              <div style="margin-bottom:10px"><small class="text-muted">Criterios de aceptación</small>
                                <div data-work-text style="white-space:pre-line;color:#334155"><?= e($t['acceptance_criteria']) ?></div></div>
                            <?php endif; ?>
                            <?php if (!empty($t['evidence_notes'])): ?>
                              <div><small class="text-muted">Evidencia esperada</small>
                                <div data-work-text style="white-space:pre-line;color:#334155"><?= e($t['evidence_notes']) ?></div></div>
                            <?php endif; ?>
                          </div>
                        </div>
                      </div>
                    <?php endif; ?>
                  </div>
                </div>
                <?php personal_progress_field('task', $t, $personalProgress); ?>
                <div class="assignment-card-actions">
                  <?php if ($canUpload): ?>
                    <button type="button" class="btn btn-primary btn-small js-open-upload"
                        data-action="submit_task" data-id="" data-task="<?= (int)$t['id'] ?>" data-obj=""
                        style="width:auto"><?= $ICON_UPLOAD_RAW ?> Entregar</button>
                  <?php endif; ?>
                  <?= chatButton($chatUid, $chatName, ['task_id' => (int)$t['id']], 'mis-asignaciones.php', $rawIcons) ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

      <!-- ============ OBJETIVOS ============ -->
      <section class="assignment-section" id="my-objectives">
        <div class="card-header">
          <h3><?= $ICON_TARGET_RAW ?> Mis objetivos</h3>
          <?php if ($pendingObjectives > 0): ?>
            <span class="badge badge-success"><?= $pendingObjectives ?> en curso</span>
          <?php endif; ?>
        </div>
        <?php if (!$objectives): ?>
          <p style="color:#94a3b8;padding:16px 20px 8px">No hay objetivos en esta vista. Cambia el filtro para consultar el historial.</p>
        <?php else: ?>
          <div class="assignment-cards">
            <?php foreach ($objectives as $o):
              $progress = (int)$o['progress'];
              $progressColor = $o['status'] === 'en_riesgo' ? '#dc2626' : ($progress >= 80 ? '#16a34a' : company_brand_color(current_company_id()));
              $canUpload = $o['status'] !== 'completado' && in_array($o['delivery_status'] ?? '', ['', 'pendiente', 'rechazado'], true);
            ?>
              <div class="assignment-work-card">
                <div class="assignment-card-content">
                  <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                    <strong data-work-text style="font-size:14px"><?= e($o['title']) ?></strong>
                    <?= badge($o['status']) ?>
                    <?php if ($o['status'] === 'en_riesgo'): ?><span class="badge badge-danger">En riesgo</span><?php endif; ?>
                  </div>
                  <details class="assignment-detail"><summary>Ver detalles del objetivo</summary><div><p data-work-text><?= nl2br(e($o['description'] ?: 'No se añadió una descripción.')) ?></p></div></details>
                  <div style="display:flex;align-items:center;gap:10px;margin-top:6px;font-size:12px;color:#64748b">
                    <?php if ($o['due_date']): ?><span>Fecha límite: <strong><?= fecha($o['due_date'], 'd M Y') ?></strong></span><?php endif; ?>
                    <?php if ($o['dept_name']): ?><span><span data-pm-key="ui.department_3"><?= e(pm_text('ui.department_3')) ?></span> <span<?= pm_department_attrs($o['dept_name']) ?>><?= e($o['dept_name']) ?></span></span><?php endif; ?>
                  </div>

                </div>
                <?php personal_progress_field('objective', $o, $personalProgress); ?>
                <div class="assignment-card-actions">
                  <?php if ($canUpload): ?>
                    <button type="button" class="btn btn-primary btn-small js-open-upload"
                        data-action="submit_objective" data-id="" data-task="" data-obj="<?= (int)$o['id'] ?>"
                        style="width:auto"><?= $ICON_UPLOAD_RAW ?> Entregar</button>
                  <?php endif; ?>

                  <?= chatButton($topSupUid, $topSupName, ['objective_id' => (int)$o['id']], 'mis-asignaciones.php', $rawIcons) ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

      <!-- ============ ENTREGABLES ============ -->
      <section class="assignment-section" id="my-deliverables">
        <div class="card-header">
          <h3><?= $ICON_PACKAGE_RAW ?> Entregables</h3>
          <?php if ($pendingDeliverables > 0): ?>
            <span class="badge badge-warning"><?= $pendingDeliverables ?> por subir</span>
          <?php endif; ?>
        </div>
        <?php if (!$deliverables): ?>
          <p style="color:#94a3b8;padding:16px 20px 8px">No hay entregables en esta vista. Cambia el filtro para consultar el historial.</p>
        <?php else: ?>
          <div class="assignment-cards">
            <?php foreach ($deliverables as $d): ?>
              <?php
                $needUpload = in_array($d['status'], ['pendiente','rechazado'], true);
                $chatUid = (int)($d['reviewer_user_id'] ?: $topSupUid);
                $chatName = $d['reviewer_name'] ?: $topSupName;
              ?>
              <div class="assignment-work-card">
                <div class="assignment-card-content">
                  <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                    <strong data-work-text style="font-size:14px"><?= e($d['title']) ?></strong>
                    <?= badge($d['status']) ?>
                  </div>
                  <details class="assignment-detail"><summary>Ver detalles del entregable</summary><div><p data-work-text><?= nl2br(e($d['description'] ?? 'Sin descripción adicional.')) ?></p><?php if (!empty($d['feedback'])): ?><strong>Observaciones del revisor</strong><p><?= nl2br(e($d['feedback'])) ?></p><?php endif; ?></div></details>
                  <div style="font-size:12px;color:#64748b;margin-top:4px">
                    <?php if ($d['obj_title']): ?><span style="margin-right:10px">Objetivo: <?= e($d['obj_title']) ?></span><?php endif; ?>
                    <?php if ($d['task_title']): ?><span style="margin-right:10px">Tarea: <?= e($d['task_title']) ?></span><?php endif; ?>
                    <?php if ($d['due_date']): ?><span>Fecha límite: <strong><?= fecha($d['due_date'], 'd M Y') ?></strong></span><?php endif; ?>
                    <?= deliverable_score_badge($d) ?>
                    <?php
                    $dTaskId = (int)($d['task_id'] ?? 0);
                    if ($dTaskId > 0 && !empty($myReqByTask[$dTaskId])):
                      $nInd = 0;
                      foreach ($myReqByTask[$dTaskId] as $_r) { if ((int)$_r['is_required'] === 1) $nInd++; }
                    ?>
                      <button class="link-btn" onclick="openModal('myReqModal<?= (int)$d['id'] ?>')">
                        <?= count($myReqByTask[$dTaskId]) ?> requisito<?= count($myReqByTask[$dTaskId]) > 1 ? 's' : '' ?> de aceptación<?= $nInd ? ' (' . $nInd . ' indispensable' . ($nInd > 1 ? 's' : '') . ')' : '' ?>
                      </button>
                      <div class="modal-overlay" id="myReqModal<?= (int)$d['id'] ?>">
                        <div class="modal">
                          <div class="modal-header">
                            <h2>Requisitos de aceptación</h2>
                            <button class="modal-close" onclick="closeModal('myReqModal<?= (int)$d['id'] ?>')"><i data-lucide="x"></i></button>
                          </div>
                          <div class="modal-body">
                            <p data-work-text class="text-muted" style="margin-top:0"><?= e($d['title']) ?></p>
                            <?php foreach ($myReqByTask[$dTaskId] as $_r): ?>
                              <div style="border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;margin-bottom:8px">
                                <div style="font-size:13px;font-weight:600;color:#334155">
                                  <?= e($_r['label']) ?>
                                  <?php if ((int)$_r['is_required'] === 1): ?><span class="badge badge-warning">Indispensable</span><?php endif; ?>
                                </div>
                                <?php if (!empty($_r['description'])): ?>
                                  <div data-work-text class="text-muted" style="font-size:12px"><?= e($_r['description']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($_r['evidence_expected'])): ?>
                                  <div class="text-muted" style="font-size:12px">Evidencia esperada: <?= e($_r['evidence_expected']) ?></div>
                                <?php endif; ?>
                              </div>
                            <?php endforeach; ?>
                            <small class="text-muted">Un requisito indispensable sin cumplir impide que el revisor apruebe, aunque la nota sea alta.</small>
                          </div>
                        </div>
                      </div>
                    <?php endif; ?>
                    <?php $myReviews = deliverable_reviews((int)$d['id'], $companyId); ?>
                    <?php if ($myReviews): ?>
                      <button class="link-btn" onclick="openModal('myReviewsModal<?= (int)$d['id'] ?>')"><?= count($myReviews) ?> revisión<?= count($myReviews) > 1 ? 'es' : '' ?></button>
                      <div class="modal-overlay" id="myReviewsModal<?= (int)$d['id'] ?>">
                        <div class="modal">
                          <div class="modal-header">
                            <h2>Revisiones de la entrega</h2>
                            <button class="modal-close" onclick="closeModal('myReviewsModal<?= (int)$d['id'] ?>')"><i data-lucide="x"></i></button>
                          </div>
                          <div class="modal-body">
                            <?php foreach ($myReviews as $rv): ?>
                              <div style="border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;margin-bottom:8px">
                                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;font-size:13px">
                                  <span class="badge <?= $rv['decision'] === 'aprobar' ? 'badge-success' : 'badge-warning' ?>">
                                    <?= $rv['decision'] === 'aprobar' ? 'Aprobada' : 'Devuelta para corrección' ?>
                                  </span>
                                  <?php if ($rv['final_score'] !== null): ?>
                                    <span class="badge <?= e(deliverable_classification_badge($rv['classification'])) ?>">
                                      <?= e(number_format((float)$rv['final_score'], 2, ',', '.')) ?> / 100 · <?= e(deliverable_classification_label($rv['classification'])) ?>
                                      <?= !empty($rv['provisional']) ? ' (provisional)' : '' ?>
                                    </span>
                                  <?php endif; ?>
                                  <span class="text-muted"><?= e(fecha($rv['created_at'], 'd M Y H:i')) ?> · <?= e($rv['reviewer_name'] ?: 'Revisor') ?></span>
                                </div>
                                <?php $det = review_breakdown_html($rv); if ($det): ?>
                                  <div style="margin-top:6px"><?= $det ?></div>
                                <?php endif; ?>
                                <?php if (!empty($rv['feedback'])): ?>
                                  <div style="font-size:13px;color:#334155;margin-top:6px;white-space:pre-line"><?= e($rv['feedback']) ?></div>
                                <?php endif; ?>
                              </div>
                            <?php endforeach; ?>
                          </div>
                        </div>
                      </div>
                    <?php endif; ?>
                  </div>
                  <?php if ($d['feedback']): ?>
                    <div style="font-size:12px;color:#dc2626;margin-top:4px;background:#fef2f2;padding:6px 10px;border-radius:8px">
                      <strong>Feedback del revisor:</strong> <?= e($d['feedback']) ?>
                    </div>
                  <?php endif; ?>
                </div>
                <?php personal_progress_field('deliverable', $d, $personalProgress); ?>
                <div class="assignment-card-actions">
                  <?php if ($needUpload): ?>
                    <button type="button" class="btn btn-primary btn-small js-open-upload"
                        data-action="submit" data-id="<?= (int)$d['id'] ?>" data-task="" data-obj=""
                        style="width:auto"><?= $ICON_UPLOAD_RAW ?>
                      <?= $d['status'] === 'rechazado' ? 'Volver a subir' : 'Subir entrega' ?>
                    </button>
                  <?php endif; ?>
                  <?= chatButton($chatUid, $chatName, ['task_id' => (int)($d['task_id'] ?: 0), 'deliverable_id' => (int)$d['id'], 'objective_id' => (int)($d['objective_id'] ?: 0)], 'mis-asignaciones.php', $rawIcons) ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

      </div>
      <!-- ============ MODAL: SUBIR ENTREGA ============ -->
      <div class="modal-overlay" id="uploadModal">
        <div class="modal">
          <div class="modal-header">
            <h2>Subir entrega</h2>
            <button class="modal-close" onclick="closeModal('uploadModal')"><i data-lucide="x"></i></button>
          </div>
          <form class="modal-body" method="post" action="actions/deliverables.php" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" id="uploadAction" value="">
            <input type="hidden" name="id" id="uploadId" value="">
            <input type="hidden" name="task_id" id="uploadTaskId" value="">
            <input type="hidden" name="objective_id" id="uploadObjId" value="">
            <input type="hidden" name="return_to" value="mis-asignaciones.php">
            <p class="text-muted" style="margin-top:0">Sube el archivo que evidencia el trabajo terminado de esta asignación.</p>
            <div class="form-group">
              <label>Archivo (PDF, Word, Excel, imagen o ZIP)</label>
              <input type="file" name="archive" class="form-input" required
                     accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.png,.jpg,.jpeg,.gif,.webp,.zip">
              <small class="text-muted">Tamaño máximo: 20 MB.</small>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('uploadModal')">Cancelar</button>
              <button type="submit" class="btn btn-primary btn-small"><?= $ICON_UPLOAD_RAW ?> Enviar entrega</button>
            </div>
          </form>
        </div>
      </div>

      <!-- ============ MODAL: SOLICITUD DE CONVERSACIÓN ============ -->
      <div class="modal-overlay" id="reasonModal">
        <div class="modal">
          <div class="modal-header">
            <h2>Solicitud de conversación</h2>
            <button class="modal-close" onclick="closeModal('reasonModal')"><i data-lucide="x"></i></button>
          </div>
          <div class="modal-body">
            <form method="post" action="actions/conversations.php">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="open">
              <input type="hidden" name="user_id" id="reasonUserId" value="">
              <input type="hidden" name="task_id" id="reasonTaskId" value="">
              <input type="hidden" name="deliverable_id" id="reasonDeliverableId" value="">
              <input type="hidden" name="objective_id" id="reasonObjectiveId" value="">
              <input type="hidden" name="return_to" id="reasonReturnTo" value="mis-asignaciones.php">
              <p style="color:#64748b;font-size:13px;margin:0 0 8px">Para hablar con <strong id="reasonUserName">...</strong>, indica el motivo:</p>
              <textarea name="reason" id="reasonText" rows="3" style="width:100%;padding:10px;border:1px solid #e2e8f0;border-radius:10px;font-size:13px" required></textarea>
              <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:14px">
                <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('reasonModal')">Cancelar</button>
                <button class="btn btn-primary btn-small">Enviar solicitud</button>
              </div>
            </form>
          </div>
        </div>
      </div>

      <script>
        (function () {
          // --- Abrir modal de subir ---
          document.querySelectorAll('.js-open-upload').forEach(function (btn) {
            btn.addEventListener('click', function () {
              document.getElementById('uploadAction').value = btn.dataset.action || 'submit';
              document.getElementById('uploadId').value = btn.dataset.id || '';
              document.getElementById('uploadTaskId').value = btn.dataset.task || '';
              document.getElementById('uploadObjId').value = btn.dataset.obj || '';
              openModal('uploadModal');
            });
          });

          // --- Abrir modal de solicitud de conversación ---
          document.querySelectorAll('.js-open-reason').forEach(function (btn) {
            btn.addEventListener('click', function () {
              document.getElementById('reasonUserId').value = btn.dataset.uid || '';
              document.getElementById('reasonUserName').innerText = btn.dataset.name || '';
              document.getElementById('reasonTaskId').value = btn.dataset.task || '';
              document.getElementById('reasonDeliverableId').value = btn.dataset.deliverable || '';
              document.getElementById('reasonObjectiveId').value = btn.dataset.objective || '';
              document.getElementById('reasonReturnTo').value = btn.dataset.return || 'mis-asignaciones.php';
              openModal('reasonModal');
            });
          });

          if (window.lucide) { try { lucide.createIcons(); } catch (e) {} }
        })();
      </script>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
