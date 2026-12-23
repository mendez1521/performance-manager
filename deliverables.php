<?php
/**
 * Entregables - asignación, entrega de archivos y aprobación/revisión.
 * Conectada a la base de datos real.
 */
require_once __DIR__ . '/includes/boot.php';
require_login();
require_once __DIR__ . '/includes/work_progress.php';
require_permission('entregables.ver');

$user = $GLOBALS['current_user'];
$companyId = current_company_id();
$directSupervisors = direct_supervisor_map($companyId);
$employeeOptionsScope = employee_scope_sql('e.id');
$objectiveOptionsScope = resource_scope_sql('objectives','objectives');
$taskOptionsScope = resource_scope_sql('tasks','tasks');

// Migración idempotente: asegura columnas de calificación e historial (no borra nada).
deliverables_ensure_review_schema();

// Quien puede revisar ve todos los entregables; el resto ve los suyos y los que revisa
$isAdmin = can('entregables.revisar');

$myId = (int)$user['id'];
$taskFocus = max(0,(int)($_GET['task']??0));
$objectiveFocus = max(0,(int)($_GET['objective']??0));
$itemFocus = max(0,(int)($_GET['item']??0));
$reviewView = ($taskFocus || $objectiveFocus || $itemFocus) ? 'all' : (in_array($_GET['view'] ?? '', ['entregado','pendiente','rechazado','aprobado','all'], true) ? $_GET['view'] : ($isAdmin ? 'entregado' : 'pendiente'));
$viewSql = $reviewView === 'all' ? '' : ($reviewView === 'aprobado' ? " AND del.status IN ('aprobado','completada')" : " AND del.status = '" . $reviewView . "'");

// ---- Entregables (revisores ven todos; empleado ve los suyos) ----
$scope = $isAdmin ? '' : "AND (emp.user_id = $myId OR remp.user_id = $myId)";
$scope = ' AND ' . resource_scope_sql('deliverables','del');
$deliverables = Database::query(
    "SELECT del.id, del.title, del.description, del.due_date, del.delivered_at, del.response_days,
            del.submitted_at, del.task_id, del.objective_id, del.employee_id,
            del.original_due_date, del.correction_due_date, del.evaluation_kind,
            del.status, del.file_path, del.file_name, del.feedback,
            del.score_quality, del.score_compliance, del.score_punctuality,
            del.final_score, del.classification, del.review_round, del.reviewer_user_id,
            u.name AS employee_name, u.avatar AS employee_avatar, emp.user_id AS emp_user,
            ru.name AS reviewer_name,
            o.title AS objective_title,
            t.title AS task_title
     FROM deliverables del
     JOIN employees emp ON emp.id = del.employee_id AND emp.company_id = del.company_id
     JOIN users u ON u.id = emp.user_id
     LEFT JOIN employees remp ON remp.id = del.reviewer_id AND remp.company_id = del.company_id
     LEFT JOIN users ru ON ru.id = remp.user_id
     LEFT JOIN objectives o ON o.id = del.objective_id
     LEFT JOIN tasks t ON t.id = del.task_id
     WHERE del.company_id = $companyId
     $scope $viewSql " . ($taskFocus ? " AND del.task_id = $taskFocus" : '') . ($objectiveFocus ? " AND del.objective_id = $objectiveFocus" : '') . ($itemFocus ? " AND del.id = $itemFocus" : '') . "
     ORDER BY del.id DESC"
);

// ---- Historial de revisiones de las entregas visibles ----
$reviewsByDel = [];
$visibleIds = array_map(fn($d) => (int)$d['id'], $deliverables);
if ($visibleIds) {
    $inIds = implode(',', array_map('intval', $visibleIds));
    $rows = Database::query(
        "SELECT dr.*, u.name AS reviewer_name
         FROM deliverable_reviews dr
         LEFT JOIN users u ON u.id = dr.reviewer_user_id
         WHERE dr.company_id = ? AND dr.deliverable_id IN ($inIds)
         ORDER BY dr.id ASC",
        [$companyId]
    ) ?: [];
    foreach ($rows as $r) $reviewsByDel[(int)$r['deliverable_id']][] = $r;
}

// ---- Requisitos por tarea (para el formulario de revision: el empleado los ve antes de entregar) ----
$reqByTask = [];
$taskIdsVisible = [];
foreach ($deliverables as $d) {
    $tid = (int)($d['task_id'] ?? 0);
    if ($tid > 0 && !isset($taskIdsVisible[$tid])) $taskIdsVisible[$tid] = true;
}
foreach (array_keys($taskIdsVisible) as $tid) {
    $reqs = task_requirements($tid, $companyId);
    if ($reqs) $reqByTask[$tid] = $reqs;
}

// ---- Stats (calculadas del conjunto visible) ----
$stats = ['pendiente' => 0, 'entregado' => 0, 'aprobado' => 0, 'rechazado' => 0, 'completada' => 0];
foreach ($deliverables as $d) {
    $stats[$d['status']] = isset($stats[$d['status']]) ? $stats[$d['status']] + 1 : 0;
}
$completedDeliverables = $stats['aprobado'] + $stats['completada'];
$avgDays = 0;
$n = 0;
foreach ($deliverables as $d) {
    if ($d['response_days'] !== null) { $avgDays += (float)$d['response_days']; $n++; }
}
$avgDays = $n ? round($avgDays / $n, 1) : 0;

// ---- Selects para el modal de creación ----
$employees = Database::query(
    "SELECT e.id, u.name FROM employees e JOIN users u ON u.id=e.user_id WHERE e.company_id = $companyId AND $employeeOptionsScope ORDER BY u.name"
);
$objectives = Database::query(
    "SELECT id, title FROM objectives WHERE company_id = $companyId AND $objectiveOptionsScope AND status <> 'completado' ORDER BY title"
);
$tasks = Database::query(
    "SELECT id, title FROM tasks WHERE company_id = $companyId AND $taskOptionsScope AND status <> 'completada' ORDER BY title"
);

$avatarColors = ['#dbeafe','#fce7f3','#dcfce7','#f5f3ff','#fef3c7','#e0e7ff'];

$active_page = 'deliverables';
$page_title = 'Entregables';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="page-header">
        <div>
          <h1>Entregables</h1>
          <p class="page-subtitle">Asigna entregas, recibe los archivos y aprueba o rechaza</p>
        </div>
        <div class="page-actions">
          <a class="btn btn-outline btn-small" href="continuous-deliverables.php" data-pm-key="ui.ongoing_deliverables"><?= e(pm_text('ui.ongoing_deliverables')) ?></a>
          <?php if (can('entregables.crear')): ?>
            <button class="btn btn-primary btn-small" onclick="openModal('deliverableModal')"><i data-lucide="plus"></i> <span data-pm-key="ui.new_deliverable"><?= e(pm_text('ui.new_deliverable')) ?></span></button>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($f = flash('success')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#dcfce7;color:#16a34a;border-radius:10px;padding:12px;display:block"><?= e($f) ?></div>
      <?php endif; ?>
      <?php if ($err = flash('error')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#fee2e2;color:#dc2626;border-radius:10px;padding:12px;display:block"><?= e($err) ?></div>
      <?php endif; ?>

      <form id="review-history" data-live-filter class="work-view-filter" method="get">
        <div><label for="delivery-view">Filtrar entregas</label><p>Selecciona En revisión para aprobar, devolver y calificar el trabajo recibido.</p></div>
        <select id="delivery-view" name="view" class="form-select">
          <?php foreach (['entregado'=>'En revisión','pendiente'=>'Pendientes de entrega','rechazado'=>'Devueltas para corrección','aprobado'=>'Aprobadas / finalizadas','all'=>'Todo el historial'] as $key=>$label): ?><option value="<?= $key ?>" <?= $reviewView===$key?'selected':'' ?>><?= $label ?></option><?php endforeach; ?>
        </select><button class="btn btn-primary btn-small" type="submit">Aplicar filtro</button>
      </form>
      <div class="stats-cards stats-cards-sm">
        <div class="stat-card">
          <div class="stat-icon orange"><i data-lucide="clock"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $stats['entregado'] ?></span>
            <span class="stat-label">Por revisar</span>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon gray"><i data-lucide="hourglass"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $stats['pendiente'] ?></span>
            <span class="stat-label">Pendientes de subida</span>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon green"><i data-lucide="check"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $completedDeliverables ?></span>
            <span class="stat-label">Completados</span>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon red"><i data-lucide="x"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $stats['rechazado'] ?></span>
            <span class="stat-label">Rechazados</span>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-icon blue"><i data-lucide="timer"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= number_format($avgDays, 1) ?>d</span>
            <span class="stat-label">Tiempo prom. respuesta</span>
          </div>
        </div>
      </div>

      <?php $statusLabels = [
          'pendiente' => ['Pendiente de subida', 'badge-warning'],
          'entregado' => ['En revisión', 'badge-info'],
          'aprobado'  => ['Aprobado', 'badge-success'],
          'completada'=> ['Completada', 'badge-success'],
          'rechazado' => ['Rechazado', 'badge-danger'],
      ]; ?>

      <div class="card deliverables-table-card">
        <div class="card-header">
          <h3>Entregas</h3>
        </div>
        <table class="data-table deliverables-data-table">
          <thead>
            <tr>
              <th>Entregable</th>
              <th>Empleado</th>
              <th>Archivo</th>
              <th>F. límite</th>
              <th>Entrega</th>
              <th>Revisado por</th>
              <th>Nota</th>
              <th>Estado</th>
              <th>Acciones</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$deliverables): ?>
              <tr><td colspan="9" class="text-muted">No hay entregas en esta vista. Cambia el filtro para consultar otros estados.</td></tr>
            <?php endif; ?>
            <?php foreach ($deliverables as $i => $d): ?>
              <?php $st = $d['status']; $lb = $statusLabels[$st] ?? ['Pendiente', 'badge-secondary']; ?>
              <?php $canSubmitRow = !$isAdmin && (int)$d['emp_user'] === $myId && in_array($st, ['pendiente','rechazado'], true); ?>
              <?php $canSubmitAdmin = $isAdmin && in_array($st, ['pendiente','rechazado'], true); ?>
              <?php $canReview = $isAdmin && $st === 'entregado' && (int)$d['employee_id'] !== my_employee_id() && scoped_resource('deliverables',(int)$d['id'],true); ?>
              <tr>
                <td>
                  <strong data-work-text><?= e($d['title']) ?></strong>
                  <?php work_progress_field('deliverable', $d, $d['employee_id'], 'deliverables.php'); ?>
                  <?php if ($d['objective_title'] || $d['task_title']): ?>
                    <br><small class="text-muted">
                      <?php if ($d['objective_title']): ?>Objetivo: <?= e(mb_substr($d['objective_title'], 0, 35)) ?><?php endif; ?>
                      <?php if ($d['objective_title'] && $d['task_title']): ?> · <?php endif; ?>
                      <?php if ($d['task_title']): ?>Tarea: <?= e(mb_substr($d['task_title'], 0, 35)) ?><?php endif; ?>
                    </small>
                  <?php endif; ?>
                  <?php if ($d['description']): ?><br><small data-work-text class="text-muted"><?= e(mb_substr($d['description'], 0, 60)) ?><?= mb_strlen($d['description']) > 60 ? '…' : '' ?></small><?php endif; ?>
                </td>
                <td><div class="cell-user"><?= person_avatar_html($d['employee_name'], $d['employee_avatar'] ?? '', 'avatar avatar-sm') ?><?= e($d['employee_name']) ?></div></td>
                <td>
                  <?php if ($d['file_path']): ?>
                    <a href="download.php?id=<?= (int)$d['id'] ?>" class="file-link" title="Descargar <?= e($d['file_name']) ?>"><i data-lucide="paperclip"></i><?= e(mb_substr($d['file_name'] ?: 'Archivo', 0, 24)) ?><?= mb_strlen($d['file_name'] ?? '') > 24 ? '…' : '' ?></a>
                  <?php else: ?>
                    <span class="text-muted">—</span>
                  <?php endif; ?>
                </td>
                <td><?= fecha($d['due_date']) ?></td>
                <td><?= fecha($d['delivered_at'], 'd M Y') ?></td>
                <td><?= e($d['reviewer_name'] ?: '—') ?></td>
                <td>
                  <?php $sd = deliverable_score_display($d); ?>
                  <?php if ($sd['score'] !== null): ?>
                    <span class="badge <?= $sd['badge'] ?>" title="Nota ponderada por criterios"><?= e(number_format($sd['score'], 1, ',', '.')) ?> · <?= e($sd['label']) ?></span>
                  <?php elseif ($sd['legacy']): ?>
                    <span class="badge badge-secondary" title="Aprobación registrada antes de la calificación por criterios">Aprobación anterior sin calificación</span>
                  <?php else: ?>
                    <span class="text-muted">—</span>
                  <?php endif; ?>
                  <?php $hist = $reviewsByDel[(int)$d['id']] ?? []; ?>
                  <?php if ($hist): ?>
                    <button class="link-btn" onclick="openModal('reviewsModal<?= (int)$d['id'] ?>')"><?= count($hist) ?> revisión<?= count($hist) > 1 ? 'es' : '' ?></button>
                    <div class="modal-overlay" id="reviewsModal<?= (int)$d['id'] ?>">
                      <div class="modal">
                        <div class="modal-header">
                          <h2>Historial de revisiones</h2>
                          <button class="modal-close" onclick="closeModal('reviewsModal<?= (int)$d['id'] ?>')"><i data-lucide="x"></i></button>
                        </div>
                        <div class="modal-body">
                          <p data-work-text class="text-muted" style="margin-top:0"><?= e($d['title']) ?></p>
                          <?php foreach ($hist as $rv): ?>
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
                    <span class="text-muted">Revisión #<?= (int)$rv['attempt'] ?> · <?= e(fecha($rv['created_at'], 'd M Y H:i')) ?> · <?= e($rv['reviewer_name'] ?: 'Revisor') ?></span>
                  </div>
                  <?php
                  $det = review_breakdown_html($rv);
                  if ($det): ?><div style="margin-top:6px"><?= $det ?></div><?php endif; ?>
                              <?php if (!empty($rv['feedback'])): ?>
                                <div style="font-size:13px;color:#334155;margin-top:6px;white-space:pre-line"><?= e($rv['feedback']) ?></div>
                              <?php endif; ?>
                            </div>
                          <?php endforeach; ?>
                        </div>
                      </div>
                    </div>
                  <?php endif; ?>
                </td>
                <td>
                  <span class="badge <?= $lb[1] ?>"><?= e($lb[0]) ?></span>
                  <?php if ($d['status'] === 'rechazado' && $d['feedback']): ?>
                    <button class="link-btn" onclick="openModal('feedbackModal<?= (int)$d['id'] ?>')">ver comentario</button>
                    <div class="modal-overlay" id="feedbackModal<?= (int)$d['id'] ?>">
                      <div class="modal">
                        <div class="modal-header"><h2>Comentario del revisor</h2><button class="modal-close" onclick="closeModal('feedbackModal<?= (int)$d['id'] ?>')"><i data-lucide="x"></i></button></div>
                        <div class="modal-body"><p class="text-muted" style="white-space:pre-line"><?= e($d['feedback']) ?></p></div>
                      </div>
                    </div>
                  <?php endif; ?>
                </td>
                <td>
                  <div style="display:flex;gap:6px">
                    <?php if ((int)$d['employee_id'] === my_employee_id() || can('entregables.revisar')): ?>
                    <?php endif; ?>
                    <?php if ($canSubmitRow || $canSubmitAdmin): ?>
                      <button class="btn-icon" title="Subir archivo" onclick="openModal('uploadModal'); document.getElementById('uploadModalId').value=<?= (int)$d['id'] ?>"><i data-lucide="upload"></i></button>
                    <?php endif; ?>
                    <?php if ($canReview): ?>
                      <button class="btn btn-primary btn-small review-open-button" onclick="openReviewModal(<?= (int)$d['id'] ?>)"><i data-lucide="shield-check"></i> Revisar y calificar</button>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <!-- Modal crear entregable -->
      <div class="modal-overlay" id="deliverableModal">
        <div class="modal">
          <div class="modal-header">
            <h2>Nuevo entregable</h2>
            <button class="modal-close" onclick="closeModal('deliverableModal')"><i data-lucide="x"></i></button>
          </div>
          <form class="modal-body" method="post" action="actions/deliverables.php">
            <?= csrf_field() ?>
<?php assignment_recipient_field(); ?>
            <input type="hidden" name="action" value="create">
            <div class="form-group">
              <label>Nombre del entregable</label>
              <p class="text-muted">Para un entregable principal, deja vacíos los campos de tarea y objetivo de origen. Después podrás vincular sus actividades desde «Ver actividades».</p>
              <input type="text" name="title" class="form-input" placeholder="Ej: Informe financiero mensual" required>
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
              <div class="form-group">
                <label>Tarea relacionada</label>
                <select name="task_id" class="form-select">
                  <option value="">Ninguna</option>
                  <?php foreach ($tasks as $tk): ?>
                    <option value="<?= (int)$tk['id'] ?>" data-work-text><?= e($tk['title']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <div class="form-row">
              <div class="form-group">
                <label>Fecha límite de entrega</label>
                <input type="date" name="due_date" class="form-input">
              </div>
              <div class="form-group">
                <label>Descripción</label>
                <input type="text" name="description" class="form-input" placeholder="Instrucciones breves...">
              </div>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('deliverableModal')">Cancelar</button>
              <button type="submit" class="btn btn-primary btn-small">Asignar entrega</button>
            </div>
          </form>
        </div>
      </div>

      <!-- Modal subir archivo -->
      <div class="modal-overlay" id="uploadModal">
        <div class="modal">
          <div class="modal-header">
            <h2>Subir entrega</h2>
            <button class="modal-close" onclick="closeModal('uploadModal')"><i data-lucide="x"></i></button>
          </div>
          <form class="modal-body" method="post" action="actions/deliverables.php" enctype="multipart/form-data">
            <?= csrf_field() ?>
<input type="hidden" name="action" value="submit">
            <input type="hidden" name="id" id="uploadModalId" value="">
            <div class="form-group">
              <label>Archivo (PDF, Word, Excel, imagen o ZIP)</label>
              <input type="file" name="archive" class="form-input" required
                     accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.png,.jpg,.jpeg,.gif,.webp,.zip">
              <small class="text-muted">Tamaño máximo: 20 MB.</small>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('uploadModal')">Cancelar</button>
              <button type="submit" class="btn btn-primary btn-small"><i data-lucide="upload"></i> Enviar entrega</button>
            </div>
          </form>
        </div>
      </div>

      <!-- Modal revisar / aprobar -->
      <div class="modal-overlay" id="reviewModal">
        <div class="modal">
          <div class="modal-header">
            <h2>Revisar entrega</h2>
            <button class="modal-close" onclick="closeModal('reviewModal')"><i data-lucide="x"></i></button>
          </div>
          <form class="modal-body" method="post" action="actions/deliverables.php" id="reviewForm" onsubmit="return validateReviewForm()">
            <?= csrf_field() ?>
<input type="hidden" name="action" value="review">
            <input type="hidden" name="id" id="reviewModalId" value="">
            <p class="text-muted" id="reviewModalTitle" style="margin-top:0"></p>
            <div class="form-group">
              <label>Decisión de la revisión</label>
              <div style="display:flex;gap:16px;margin-top:6px;flex-wrap:wrap">
                <label class="review-option"><input type="radio" name="decision" value="aprobar" checked onchange="updateReviewPreview()"> Aprobar entrega</label>
                <label class="review-option"><input type="radio" name="decision" value="devolver" onchange="updateReviewPreview()"> Devolver para corrección</label>
              </div>
            </div>

            <div class="form-group">
              <label>Calificación por niveles</label>
              <?= deliverable_criteria_rows_html('level') ?>
              <div id="reviewPunctualityBlock"></div>
              <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;padding:10px 12px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc">
                <span style="font-size:13px;color:#334155">Nota ponderada: <strong id="reviewScoreValue">—</strong></span>
                <span class="badge badge-secondary" id="reviewClassValue">Sin nota</span>
                <span class="badge badge-secondary" id="reviewProvisionalValue" style="display:none">Provisional</span>
                <small class="text-muted">Vista previa: el servidor calcula y guarda la nota. Al devolver, si calificas queda como <b>provisional</b> y no completa la tarea.</small>
              </div>
            </div>

            <div class="form-group">
              <label>Requisitos de la tarea<?= $reqByTask ? ' (obligatorio evaluar cada uno)' : '' ?></label>
              <div id="reviewRequirementsBlock"></div>
              <small class="text-muted" id="reviewRequirementsHint">Un requisito <b>indispensable</b> sin cumplir impide aprobar, aunque la nota sea alta.</small>
            </div>

            <div class="form-group">
              <label for="reviewFeedback" id="reviewFeedbackLabel">Comentario para el empleado (obligatorio si devuelves)</label>
              <textarea name="feedback" id="reviewFeedback" class="form-input" rows="3" placeholder="Ej: Falta la firma del cliente..."></textarea>
            </div>

            <div class="form-group" id="reviewCorrectionBlock" style="display:none">
              <label>Nueva fecha límite de corrección (opcional)</label>
              <input type="date" name="correction_due_date" id="reviewCorrectionDate" class="form-input">
              <small class="text-muted">El tiempo que la entrega permanezca esperando revisión no cuenta en su contra.</small>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('reviewModal')">Cancelar</button>
              <button type="submit" class="btn btn-primary btn-small">Guardar revisión</button>
            </div>
          </form>
        </div>
      </div>

      <script>
        // Títulos de las entregas (solo informational, para saber cuál se está revisando).
        window.__DELIVERABLE_TITLES__ = <?= json_encode(array_column($deliverables, 'title', 'id'), JSON_UNESCAPED_UNICODE) ?>;
        // Requisitos por entrega (los mismos que ve el empleado antes de entregar).
        window.__DELIVERABLE_REQUIREMENTS__ = <?= json_encode(
            (function () use ($deliverables, $reqByTask) {
                $out = [];
                foreach ($deliverables as $d) {
                    $tid = (int)($d['task_id'] ?? 0);
                    $out[(int)$d['id']] = ($tid > 0 && isset($reqByTask[$tid]))
                        ? deliverable_requirements_rows_html($tid, current_company_id())
                        : '';
                }
                return $out;
            })(),
            JSON_UNESCAPED_UNICODE
        ) ?>;
        // Bloque de puntualidad por entrega (lo calcula el servidor).
        window.__DELIVERABLE_PUNCTUALITY__ = <?= json_encode(
            (function () use ($deliverables) {
                $out = [];
                foreach ($deliverables as $d) {
                    $out[(int)$d['id']] = deliverable_punctuality_row_html($d, current_company_id());
                }
                return $out;
            })(),
            JSON_UNESCAPED_UNICODE
        ) ?>;

        function esc(s) {
          var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML;
        }
        window.deliverableEsc = esc;

        function reviewDecision() {
          var sel = document.querySelector('input[name="decision"]:checked');
          return sel ? sel.value : 'aprobar';
        }
        window.reviewDecision = reviewDecision;

        /** Descripción del nivel elegido en cada criterio. */
        function updateLevelDescriptions() {
          var rows = document.querySelectorAll('#reviewForm .review-criterion:not([data-computed])');
          for (var i = 0; i < rows.length; i++) {
            var sel = rows[i].querySelector('select.js-level');
            var out = rows[i].querySelector('.js-level-desc');
            if (!sel || !out) continue;
            var descs = {};
            try { descs = JSON.parse(rows[i].getAttribute('data-descriptions') || '{}'); } catch (e) { descs = {}; }
            out.textContent = sel.value ? (descs[sel.value] || '') : '';
          }
        }
        window.updateLevelDescriptions = updateLevelDescriptions;

        /**
         * Vista previa de la nota ponderada y su clasificación.
         * Si la puntualidad no aplica, su peso se redistribuye entre los
         * criterios presentes (mismo criterio que el servidor).
         */
        function updateReviewPreview() {
          var isApprove = reviewDecision() === 'aprobar';
          var corrBlock = document.getElementById('reviewCorrectionBlock');
          if (corrBlock) corrBlock.style.display = isApprove ? 'none' : '';
          var provEl = document.getElementById('reviewProvisionalValue');
          if (provEl) provEl.style.display = isApprove ? 'none' : '';
          var lbl = document.getElementById('reviewFeedbackLabel');
          updateLevelDescriptions();

          var selects = document.querySelectorAll('#reviewForm select.js-level');
          var low = Array.from(selects).some(s => s.value && Number(s.selectedOptions[0]?.dataset.score) < 85);
          var feedback = document.getElementById('reviewFeedback');
          if (feedback) feedback.required = !isApprove || low;
          if (lbl) {
            lbl.dataset.pmKey = !isApprove ? 'review.return' : low ? 'review.low' : 'review.optional';
            if (window.pmText) lbl.textContent = window.pmText(lbl.dataset.pmKey);
          }
          var parts = [], totalW = 0, seen = 0;
          for (var i = 0; i < selects.length; i++) {
            if (!selects[i].value) continue;
            var opt = selects[i].options[selects[i].selectedIndex];
            var v = parseFloat(opt ? opt.getAttribute('data-score') : '');
            if (isNaN(v)) continue;
            var row = selects[i].closest('.review-criterion');
            var w = parseFloat(row ? row.getAttribute('data-weight') : '0');
            parts.push({ v: v, w: w });
            totalW += w;
            seen++;
          }
          var manualCount = seen;
          var punctRow = document.querySelector('#reviewPunctualityBlock .review-criterion-computed');
          if (punctRow && punctRow.getAttribute('data-applicable') === '1') {
            var pv = parseFloat(punctRow.getAttribute('data-score'));
            if (!isNaN(pv)) {
              parts.push({ v: pv, w: parseFloat(punctRow.getAttribute('data-weight')) });
              totalW += parseFloat(punctRow.getAttribute('data-weight'));
              seen++;
            }
          }

          var scoreEl = document.getElementById('reviewScoreValue');
          var classEl = document.getElementById('reviewClassValue');
          if (!scoreEl || !classEl) return;
          if (manualCount !== selects.length || selects.length !== 3 || totalW <= 0) {
            scoreEl.textContent = '—';
            classEl.textContent = 'Sin nota';
            classEl.className = 'badge badge-secondary';
            return;
          }
          var score = 0;
          for (var j = 0; j < parts.length; j++) score += parts[j].v * parts[j].w / totalW;
          score = Math.round(Math.max(0, Math.min(100, score)) * 100) / 100;
          var label = score >= 90 ? 'Excelente' : (score >= 80 ? 'Muy bueno' : (score >= 70 ? 'Cumple' : 'Requiere mejora'));
          var cls = score >= 80 ? 'badge-success' : (score >= 70 ? 'badge-info' : 'badge-warning');
          scoreEl.textContent = score.toLocaleString(window.APP_LOCALE || 'en',{minimumFractionDigits:2,maximumFractionDigits:2}) + ' / 100';
          classEl.textContent = label;
          classEl.className = 'badge ' + cls;
        }
        window.updateReviewPreview = updateReviewPreview;

        /** Última validación del cliente; el servidor vuelve a validar todo. */
        function validateReviewForm() {
          updateReviewPreview();
          var feedback = document.getElementById('reviewFeedback');
          if (feedback && feedback.required && !feedback.value.trim()) {
            alert(document.getElementById('reviewFeedbackLabel').textContent);
            feedback.focus();
            return false;
          }
          var reqs = document.querySelectorAll('#reviewForm select.js-requirement');
          for (var r = 0; r < reqs.length; r++) {
            if (reqs[r].value === '') { alert('Evalúa todos los requisitos de la tarea antes de continuar.'); return false; }
          }
          if (reviewDecision() === 'aprobar') {
            var selects = document.querySelectorAll('#reviewForm select.js-level');
            if (!selects.length) { alert('No hay criterios configurados para calificar.'); return false; }
            for (var i = 0; i < selects.length; i++) {
              if (selects[i].value === '') { alert('Para aprobar debes elegir el nivel de cumplimiento, calidad y evidencia.'); return false; }
            }
            for (var k = 0; k < reqs.length; k++) {
              var wrap = reqs[k].closest('.review-requirement');
              if (wrap && wrap.dataset.required === '1' && reqs[k].value !== 'cumple') {
                alert('No se puede aprobar: hay un requisito indispensable sin cumplir.');
                return false;
              }
            }
          } else if (document.getElementById('reviewFeedback').value.trim() === '') {
            alert('Para devolver la entrega escribe un comentario explicando qué debe mejorar.');
            return false;
          }
          return true;
        }
        window.validateReviewForm = validateReviewForm;

        /** Abre el modal de revisión con la entrega seleccionada. */
        function openReviewModal(id) {
          document.getElementById('reviewModalId').value = id;
          var titles = window.__DELIVERABLE_TITLES__ || {};
          var titleEl = document.getElementById('reviewModalTitle');
          if (titleEl) titleEl.textContent = titles[id] || '';
          var selects = document.querySelectorAll('#reviewForm select.js-level');
          for (var i = 0; i < selects.length; i++) selects[i].value = '';
          document.getElementById('reviewFeedback').value = '';
          var corr = document.getElementById('reviewCorrectionDate');
          if (corr) corr.value = '';

          var reqBlock = document.getElementById('reviewRequirementsBlock');
          var reqs = window.__DELIVERABLE_REQUIREMENTS__ || {};
          if (reqBlock) reqBlock.innerHTML = reqs[id] || '';
          var punctBlock = document.getElementById('reviewPunctualityBlock');
          var punct = window.__DELIVERABLE_PUNCTUALITY__ || {};
          if (punctBlock) punctBlock.innerHTML = punct[id] || '';

          updateReviewPreview();
          openModal('reviewModal');
        }
        window.openReviewModal = openReviewModal;
        // La vista previa se refresca al cambiar cualquier nivel o requisito.
        document.addEventListener('change', function (ev) {
          var t = ev.target;
          if (!t) return;
          if (t.classList && t.classList.contains('js-level')) { updateLevelDescriptions(); }
          if ((t.classList && (t.classList.contains('js-level') || t.classList.contains('js-requirement'))) || t.name === 'decision') {
            updateReviewPreview();
          }
        });
        document.addEventListener('DOMContentLoaded', updateReviewPreview);
        updateReviewPreview();
      </script>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
