<?php
/**
 * Entregables: crear, subir archivo (entrega) y revisar (aprobar/rechazar).
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();

$user = $GLOBALS['current_user'];
$companyId = current_company_id();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('deliverables.php');
}
require_csrf();
$action = $_POST['action'] ?? 'create';
if (empty($_POST['batch_assignment']) || $action !== 'create') assignment_action_guard('deliverables');

// Migración idempotente: asegura el estado 'completada' en el ENUM de deliverables.
// Migración idempotente: asegura la calificación por criterios y el historial de revisiones.
deliverables_ensure_status();
deliverables_ensure_review_schema();

$role = Database::value("SELECT name FROM roles WHERE id = ?", [$user['role_id'] ?? 0]);
$isAdmin = can('entregables.revisar');
$myEmp = Database::row("SELECT id FROM employees WHERE user_id = ? AND company_id = ?", [(int)$user['id'], $companyId]);

$action = $_POST['action'] ?? 'create';

// Destino de retorno tras subir (whitelist para no redirigir a cualquier URL)
$returnTo = in_array($_POST['return_to'] ?? '', ['mis-asignaciones.php', 'tasks.php', 'objectives.php', 'deliverables.php', 'continuous-deliverables.php'], true) ? $_POST['return_to'] : '';

// Guards por acción
if ($action === 'create' && !can('entregables.crear')) {
    set_flash('error', 'No tienes permisos para crear entregables.');
    redirect('deliverables.php');
}
if ($action === 'submit' && !can('entregables.ver')) {
    set_flash('error', 'No tienes permisos para subir entregas.');
    redirect('deliverables.php');
}
if ($action === 'review' && !can('entregables.revisar')) {
    set_flash('error', 'No tienes permisos para revisar entregables.');
    redirect('deliverables.php');
}
if ($action === 'submit_task' && !can('entregables.ver')) {
    set_flash('error', 'No tienes permisos para subir entregas.');
    redirect($returnTo ?: 'tasks.php');
}
if ($action === 'submit_objective' && !can('entregables.ver')) {
    set_flash('error', 'No tienes permisos para subir entregas.');
    redirect('objectives.php');
}

// ---------------------------------------------------------------
// CREAR entregable (asignar tarea de entrega a un empleado)
// ---------------------------------------------------------------
if ($action === 'create') {
    $title       = trim($_POST['title'] ?? '');
    $employeeId  = (int)($_POST['employee_id'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $dueDate     = $_POST['due_date'] ?? null;
    $taskId      = (int)($_POST['task_id'] ?? 0);
    $objectiveId = (int)($_POST['objective_id'] ?? 0);

    if ($title === '' || (!$employeeId && empty($_POST['batch_assignment']))) {
        set_flash('error', 'Completa el título y el responsable del entregable.');
        redirect('deliverables.php');
    }
    // El revisor es el empleado vinculado a quien crea (administración)
    $reviewerId = $myEmp ? (int)$myEmp['id'] : null;

    try {
        $recipients = !empty($_POST['batch_assignment']) ? assignment_batch_recipients() : [$employeeId];
        $assignmentIds = !empty($_POST['batch_assignment'])
            ? assignment_batch_assignments('deliverables', 'employee_id', $recipients)
            : [$employeeId => (int)($_POST['resolved_assignment_id'] ?? 0)];
        $createdRecipients = [];
        Database::begin();
        foreach ($recipients as $recipientId) {
            Database::execute(
                "INSERT INTO deliverables (company_id, employee_id, reviewer_id, task_id, objective_id, title, description, due_date, status, assignment_id)
                 VALUES (?,?,?,?,?,?,?,?,'pendiente',?)",
                [$companyId, $recipientId, $reviewerId, $taskId ?: null, $objectiveId ?: null, $title, $description ?: null, $dueDate ?: null, $assignmentIds[$recipientId] ?: null]
            );
            audit('deliverable.assign', 'empleado #' . $recipientId . ' ' . $title);
            $createdRecipients[] = $recipientId;
        }
        Database::commit();
        try {
            foreach ($createdRecipients as $recipientId) {
                $recipientUser = $recipientId ? employee_user_id($recipientId) : 0;
                if ($recipientUser && $recipientUser !== (int)$user['id']) {
                    create_notification($recipientUser, 'Nuevo entregable asignado',
                        'Se te asignó el entregable "' . $title . '".' . ($dueDate ? ' Fecha límite: ' . fecha($dueDate, 'd M Y') . '.' : ''), 'package');
                }
            }
        } catch (Throwable $ignored) { /* La asignación ya se guardó. */ }
        set_flash('success', count($recipients) === 1 ? 'Entregable asignado correctamente.' : count($recipients) . ' entregables asignados, uno por miembro.');
        $deliverableCreated = true;
    } catch (Throwable $e) {
        Database::rollback();
        set_flash('error', $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo crear el entregable.');
    }
    redirect(!empty($deliverableCreated) ? 'assigned-work.php?type=deliverables' : 'deliverables.php');
}

// ---------------------------------------------------------------
// SUBIR archivo (el empleado entrega el documento)
// ---------------------------------------------------------------
if ($action === 'submit') {
    $id = (int)($_POST['id'] ?? 0);
    $del = Database::row("SELECT * FROM deliverables WHERE id = ? AND company_id = ?", [$id, $companyId]);
    if (!$del) {
        set_flash('error', 'Entrega no encontrada.');
        redirect('deliverables.php');
    }
    $canSubmit = $isAdmin || ((int)$del['employee_id'] > 0 && (int)$del['employee_id'] === (int)($myEmp['id'] ?? 0));
    if (!$canSubmit) {
        set_flash('error', 'No tienes permiso para subir la entrega de este empleado.');
        redirect('deliverables.php');
    }

    $up = save_deliverable_upload('archive');
    if (!$up['ok']) {
        set_flash('error', $up['error']);
        redirect('deliverables.php');
    }

    try {
        Database::execute(
            "UPDATE deliverables
             SET file_path = ?, file_name = ?, delivered_at = CURDATE(), submitted_at = NOW(),
                 response_days = CASE WHEN due_date IS NOT NULL THEN DATEDIFF(CURDATE(), due_date) ELSE NULL END,
                 status = 'entregado', reviewed_at = NULL,
                 score_quality = NULL, score_compliance = NULL, score_punctuality = NULL,
                 final_score = NULL, classification = NULL, evaluation_kind = NULL, methodology = NULL,
                 original_due_date = COALESCE(original_due_date, due_date)
             WHERE id = ? AND company_id = ?",
            [$up['path'], $up['name'], $id, $companyId]
        );
        $reviewerUser = (int)$del['reviewer_id'] ? employee_user_id((int)$del['reviewer_id']) : 0;
        if ($reviewerUser && $reviewerUser !== (int)$user['id']) {
            create_notification($reviewerUser, 'Entrega pendiente de revisión', '"' . $del['title'] . '" fue entregado ("' . $up['name'] . '"). Revisa la entrega.', 'package');
        }
        audit('deliverable.submit', 'entrega #' . $id . ' "' . $up['name'] . '"');
        set_flash('success', 'Entrega recibida: "' . $up['name'] . '" está pendiente de revisión.');
    } catch (Exception $e) {
        @unlink($up['path']);
        set_flash('error', 'No se pudo registrar la entrega.');
    }
    redirect($returnTo ?: 'deliverables.php');
}

// ---------------------------------------------------------------
// SUBIR desde una tarea asignada (crea la entrega ligada si no existe)
// ---------------------------------------------------------------
if ($action === 'submit_task') {
    $taskId = (int)($_POST['task_id'] ?? 0);
    if ($taskId <= 0) {
        set_flash('error', 'Tarea no válida.');
        redirect($returnTo ?: 'tasks.php');
    }
    $task = Database::row("SELECT * FROM tasks WHERE id = ? AND company_id = ?", [$taskId, $companyId]);
    if (!$task) {
        set_flash('error', 'Tarea no encontrada.');
        redirect($returnTo ?: 'tasks.php');
    }
    $assigneeEmp = (int)($task['assignee_id'] ?? 0);
    if ($assigneeEmp <= 0) {
        set_flash('error', 'La tarea no tiene un empleado asignado para entregar.');
        redirect($returnTo ?: 'tasks.php');
    }
    $isAssignee = $myEmp && (int)$myEmp['id'] === $assigneeEmp;
    if (!$isAdmin && !$isAssignee) {
        set_flash('error', 'Solo el empleado asignado a la tarea puede entregar.');
        redirect($returnTo ?: 'tasks.php');
    }
    if ($task['status'] === 'completada') {
        set_flash('error', 'La tarea ya está completada, no requiere entrega adicional.');
        redirect($returnTo ?: 'tasks.php');
    }

    // Entregable existente ligado a la tarea y al empleado (el más reciente)
    $del = Database::row(
        "SELECT * FROM deliverables WHERE task_id = ? AND company_id = ? AND employee_id = ?
         ORDER BY id DESC LIMIT 1",
        [$taskId, $companyId, $assigneeEmp]
    );
    if ($del && !in_array($del['status'], ['pendiente', 'rechazado'], true)) {
        set_flash('error', 'Esta entrega ya está ' . $del['status'] . '; no se puede volver a subir.');
        redirect($returnTo ?: 'tasks.php');
    }

    $up = save_deliverable_upload('archive');
    if (!$up['ok']) {
        set_flash('error', $up['error']);
        redirect($returnTo ?: 'tasks.php');
    }

    try {
        if (!$del) {
            // Crear la entrega ligada a la tarea (el revisor queda sin asignar; lo revisa quien tenga permisos)
            $delId = (int)Database::execute(
                "INSERT INTO deliverables (company_id, employee_id, reviewer_id, task_id, objective_id, title, description, due_date, status, assignment_id)
                 VALUES (?,?,?,?,?,?,?,?,'pendiente',?)",
                [$companyId, $assigneeEmp, null, $taskId, ($task['objective_id'] ?: null), $task['title'], ($task['description'] ?: null), ($task['due_date'] && $task['due_date'] !== '0000-00-00' ? $task['due_date'] : null), $task['assignment_id']]
            );
            $del = ['id' => $delId];
        }
        Database::execute(
            "UPDATE deliverables
             SET file_path = ?, file_name = ?, delivered_at = CURDATE(), submitted_at = NOW(),
                 response_days = CASE WHEN due_date IS NOT NULL THEN DATEDIFF(CURDATE(), due_date) ELSE NULL END,
                 status = 'entregado', reviewed_at = NULL,
                 score_quality = NULL, score_compliance = NULL, score_punctuality = NULL,
                 final_score = NULL, classification = NULL, evaluation_kind = NULL, methodology = NULL,
                 original_due_date = COALESCE(original_due_date, due_date)
             WHERE id = ? AND company_id = ?",
            [$up['path'], $up['name'], (int)$del['id'], $companyId]
        );
        $creatorUser = (int)$task['created_by'] ? employee_user_id((int)$task['created_by']) : 0;
        if ($creatorUser && $creatorUser !== (int)$user['id']) {
            create_notification($creatorUser, 'Entrega pendiente de revisión', '"' . $task['title'] . '" fue entregado ("' . $up['name'] . '"). Revisa la entrega.', 'package');
        }
        audit('deliverable.submit_task', 'entrega #' . $del['id'] . ' tarea #' . $taskId . ' "' . $up['name'] . '"');
        set_flash('success', 'Entrega de la tarea "' . $task['title'] . '" recibida: "' . $up['name'] . '" está pendiente de revisión.');
    } catch (Exception $e) {
        @unlink(__DIR__ . '/../uploads/' . $up['path']);
        set_flash('error', 'No se pudo registrar la entrega.');
    }
    redirect($returnTo ?: 'tasks.php');
}

// ---------------------------------------------------------------
// SUBIR desde un objetivo asignado (crea la entrega ligada si no existe)
// ---------------------------------------------------------------
if ($action === 'submit_objective') {
    $objectiveId = (int)($_POST['objective_id'] ?? 0);
    if ($objectiveId <= 0) {
        set_flash('error', 'Objetivo no válido.');
        redirect('objectives.php');
    }
    $objective = Database::row("SELECT * FROM objectives WHERE id = ? AND company_id = ?", [$objectiveId, $companyId]);
    if (!$objective) {
        set_flash('error', 'Objetivo no encontrado.');
        redirect('objectives.php');
    }
    $responsibleEmp = (int)($objective['responsible_id'] ?? 0);
    if ($responsibleEmp <= 0) {
        set_flash('error', 'El objetivo no tiene un responsable para entregar.');
        redirect('objectives.php');
    }
    $isResponsible = $myEmp && (int)$myEmp['id'] === $responsibleEmp;
    if (!$isAdmin && !$isResponsible) {
        set_flash('error', 'Solo el responsable del objetivo puede entregar.');
        redirect('objectives.php');
    }
    if ($objective['status'] === 'completado') {
        set_flash('error', 'El objetivo ya está completado, no requiere entrega adicional.');
        redirect('objectives.php');
    }

    // Entregable existente ligado al objetivo y al responsable (el más reciente)
    $del = Database::row(
        "SELECT * FROM deliverables WHERE objective_id = ? AND company_id = ? AND employee_id = ?
         ORDER BY id DESC LIMIT 1",
        [$objectiveId, $companyId, $responsibleEmp]
    );
    if ($del && !in_array($del['status'], ['pendiente', 'rechazado'], true)) {
        set_flash('error', 'Esta entrega ya está ' . $del['status'] . '; no se puede volver a subir.');
        redirect('objectives.php');
    }

    $up = save_deliverable_upload('archive');
    if (!$up['ok']) {
        set_flash('error', $up['error']);
        redirect('objectives.php');
    }

    try {
        if (!$del) {
            $delId = (int)Database::execute(
                "INSERT INTO deliverables (company_id, employee_id, reviewer_id, task_id, objective_id, title, description, due_date, status, assignment_id)
                 VALUES (?,?,?,?,?,?,?,?,'pendiente',?)",
                [$companyId, $responsibleEmp, null, null, $objectiveId, $objective['title'], ($objective['description'] ?: null), ($objective['due_date'] && $objective['due_date'] !== '0000-00-00' ? $objective['due_date'] : null), $objective['assignment_id']]
            );
            $del = ['id' => $delId];
        }
        Database::execute(
            "UPDATE deliverables
             SET file_path = ?, file_name = ?, delivered_at = CURDATE(), submitted_at = NOW(),
                 response_days = CASE WHEN due_date IS NOT NULL THEN DATEDIFF(CURDATE(), due_date) ELSE NULL END,
                 status = 'entregado', reviewed_at = NULL,
                 score_quality = NULL, score_compliance = NULL, score_punctuality = NULL,
                 final_score = NULL, classification = NULL, evaluation_kind = NULL, methodology = NULL,
                 original_due_date = COALESCE(original_due_date, due_date)
             WHERE id = ? AND company_id = ?",
            [$up['path'], $up['name'], (int)$del['id'], $companyId]
        );
        audit('deliverable.submit_objective', 'entrega #' . $del['id'] . ' objetivo #' . $objectiveId . ' "' . $up['name'] . '"');
        set_flash('success', 'Entrega del objetivo "' . $objective['title'] . '" recibida: "' . $up['name'] . '" está pendiente de revisión.');
    } catch (Exception $e) {
        @unlink(__DIR__ . '/../uploads/' . $up['path']);
        set_flash('error', 'No se pudo registrar la entrega.');
    }
    redirect($returnTo ?: 'objectives.php');
}

// ---------------------------------------------------------------
// REVISAR (aprobar / devolver) — quien revisa es quien lo asignó
// ---------------------------------------------------------------
if ($action === 'review') {
    $id       = (int)($_POST['id'] ?? 0);
    $decision = $_POST['decision'] ?? '';
    $feedback = trim($_POST['feedback'] ?? '');
    // 'rechazar' es el nombre historico de la devolucion para correccion
    if ($decision === 'rechazar') $decision = 'devolver';

    $correctionDue = trim((string)($_POST['correction_due_date'] ?? ''));
    if ($correctionDue !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $correctionDue)) {
        $correctionDue = '';
    }

    $del = Database::row("SELECT * FROM deliverables WHERE id = ? AND company_id = ?", [$id, $companyId]);
    if (!$del) {
        set_flash('error', 'Entrega no encontrada.');
        redirect('deliverables.php');
    }
    $isReviewer = $myEmp && (int)$myEmp['id'] === (int)$del['reviewer_id'];
    if (!$isAdmin && !$isReviewer) {
        set_flash('error', 'No tienes permiso para revisar esta entrega.');
        redirect('deliverables.php');
    }
    if (!in_array($decision, ['aprobar', 'devolver'], true)) {
        set_flash('error', 'Selecciona la decisión de la revisión.');
        redirect('deliverables.php');
    }
    if ($del['status'] !== 'entregado') {
        set_flash('error', 'Solo puedes revisar entregas que estén pendientes de revisión.');
        redirect('deliverables.php');
    }

    // ---- Criterios por niveles (cumplimiento, calidad, evidencia) ----
    // La nota ponderada se calcula en el servidor; el formulario solo previsualiza.
    $criteriaKeys = ['compliance', 'quality', 'evidence'];
    $postedLevels = (isset($_POST['level']) && is_array($_POST['level'])) ? $_POST['level'] : [];
    $levels  = ['compliance' => null, 'quality' => null, 'evidence' => null];
    $scores  = ['compliance' => null, 'quality' => null, 'evidence' => null, 'punctuality' => null];
    foreach ($criteriaKeys as $k) {
        $lk  = (string)($postedLevels[$k] ?? '');
        $val = task_eval_level_value($lk);
        if ($val !== null) {
            $levels[$k] = $lk;
            $scores[$k] = $val;
        }
    }

    // ---- Puntualidad: la calcula el sistema desde el plazo vigente ----
    $punctPolicy   = task_punctuality_policy($companyId);
    $eff           = task_effective_due_date($del);
    $deliveredDate = $del['submitted_at'] ?? date('Y-m-d H:i:s');
    $punct         = task_compute_punctuality($eff['date'], $deliveredDate, $companyId, $punctPolicy, $eff['basis']);
    if ($punct['applicable']) {
        $scores['punctuality'] = (float)$punct['score'];
    }

    $applicable = $criteriaKeys;
    if ($punct['applicable']) $applicable[] = 'punctuality';
    $weights    = task_eval_weights($applicable);
    $hasManual  = ($scores['compliance'] !== null || $scores['quality'] !== null || $scores['evidence'] !== null);

    // Aprobar exige calificar los tres criterios manuales.
    if ($decision === 'aprobar' && ($scores['compliance'] === null || $scores['quality'] === null || $scores['evidence'] === null)) {
        set_flash('error', 'Para aprobar la entrega debes seleccionar el nivel de cumplimiento, calidad y evidencia.');
        redirect('deliverables.php');
    }

    // Devolver exige explicar que corregir; aprobar exige justificar niveles bajos.
    if ($decision === 'devolver' && $feedback === '') {
        set_flash('error', 'Para devolver la entrega escribe qué debe corregir el empleado.');
        redirect('deliverables.php');
    }
    $lowLevel = false;
    foreach ($criteriaKeys as $k) {
        if ($scores[$k] !== null && (float)$scores[$k] < 85.0) $lowLevel = true;
    }
    if ($lowLevel && $feedback === '') {
        set_flash('error', 'Justifica la calificación: hay criterios por debajo de "Satisfactorio".');
        redirect('deliverables.php');
    }

    // ---- Requisitos de la tarea (verificación explícita) ----
    $requirements = ((int)$del['task_id'] > 0) ? task_requirements((int)$del['task_id'], $companyId) : [];
    $postedReq    = (isset($_POST['req']) && is_array($_POST['req'])) ? $_POST['req'] : [];
    $postedReqNote = (isset($_POST['req_note']) && is_array($_POST['req_note'])) ? $_POST['req_note'] : [];
    $reqRows       = [];
    $pendingReq    = [];
    foreach ($requirements as $r) {
        $rid = (int)$r['id'];
        $st  = (string)($postedReq[$rid] ?? '');
        if (!in_array($st, ['cumple', 'parcial', 'no_cumple'], true)) $st = '';
        $note = trim((string)($postedReqNote[$rid] ?? ''));
        $reqRows[] = [
            'id'          => $rid,
            'label'       => (string)$r['label'],
            'is_required' => (int)$r['is_required'] === 1,
            'status'      => $st,
            'note'        => $note,
        ];
        if ((int)$r['is_required'] === 1 && $st !== 'cumple') {
            $pendingReq[] = (string)$r['label'];
        }
    }
    if ($requirements) {
        foreach ($reqRows as $rr) {
            if ($rr['status'] === '') {
                set_flash('error', 'Evalúa todos los requisitos de la tarea (cumple / parcial / no cumple) antes de continuar.');
                redirect('deliverables.php');
            }
        }
    }
    // Un indispensable sin cumplir NUNCA permite aprobar, aunque la nota sea alta.
    if ($decision === 'aprobar' && $pendingReq) {
        set_flash('error', 'No se puede aprobar: hay requisitos indispensables sin cumplir (' . implode(', ', $pendingReq) . ').');
        redirect('deliverables.php');
    }

    // ---- Nota: definitiva al aprobar; provisional al devolver (no cuenta). ----
    $finalScore   = null;
    $classKey     = null;
    $provisional  = 0;
    if ($decision === 'aprobar' || $hasManual) {
        $finalScore  = task_eval_weighted_score($scores, $applicable);
        $classKey    = deliverable_classification($finalScore);
        $provisional = ($decision === 'aprobar') ? 0 : 1;
    }

    $reviewWait = null;
    if (!empty($del['submitted_at'])) {
        $reviewWait = max(0, round((time() - strtotime($del['submitted_at'])) / 86400, 2));
    }
    $redist = $punct['applicable'] ? null : 'Puntualidad no aplica: su peso se reparte entre los criterios aplicables.';

    $methodology = task_eval_methodology_snapshot([
        'applicable'  => $applicable,
        'weights'     => $weights,
        'punctuality' => $punct,
    ]);

    $attempt       = (int)($del['review_round'] ?? 0) + 1;
    $reviewerEmpId = $myEmp ? (int)$myEmp['id'] : null;
    $approved      = ($decision === 'aprobar');
    $reqOk         = empty($pendingReq);
    $reqPendingText = $pendingReq ? implode('; ', $pendingReq) : null;

    $empUser   = (int)$del['employee_id'] ? employee_user_id((int)$del['employee_id']) : 0;
    $linkedTask = null;
    $linkedTaskCreator = 0;
    $linkedObjective   = null;
    $coreOk = true;

    try {
        Database::begin();

        // Bloquea la fila: dos revisores simultaneos no pueden duplicar la aprobacion.
        $lock = Database::row("SELECT status FROM deliverables WHERE id = ? AND company_id = ? FOR UPDATE", [$id, $companyId]);
        if (!$lock || $lock['status'] !== 'entregado') {
            Database::rollback();
            $coreOk = false;
        } else {
            // 1) Historial de revisiones (una fila por revision; nunca se sobrescribe)
            $reviewId = (int)Database::execute(
                "INSERT INTO deliverable_reviews
                    (company_id, deliverable_id, reviewer_employee_id, reviewer_user_id, decision, attempt,
                     score_quality, score_compliance, score_punctuality, evidence_score,
                     level_compliance, level_quality, level_evidence,
                     final_score, classification, methodology, punctuality_applicable, punctuality_basis,
                     late_days, review_wait_days, due_date_snapshot, correction_due_date, provisional,
                     requirements_ok, requirements_pending, redistribution_note, feedback, created_at)
                 VALUES (?,?,?,?,?,?, ?,?,?,?, ?,?,?, ?,?,?, ?,?, ?,?,?,?, ?, ?,?,?,?, NOW())",
                [
                    $companyId, $id, $reviewerEmpId, (int)$user['id'], $decision, $attempt,
                    $scores['quality'], $scores['compliance'], $scores['punctuality'], $scores['evidence'],
                    $levels['compliance'], $levels['quality'], $levels['evidence'],
                    $finalScore, $classKey, $methodology, $punct['applicable'] ? 1 : 0, $punct['basis'],
                    $punct['late_days'], $reviewWait, $eff['date'], $correctionDue ?: null, $provisional,
                    $reqOk ? 1 : 0, $reqPendingText, $redist, $feedback ?: null,
                ]
            );

            // 1b) Verificación de cada requisito en esta revisión
            foreach ($reqRows as $rr) {
                if ($rr['status'] === '') continue;
                Database::execute(
                    "INSERT INTO deliverable_review_requirements
                        (company_id, review_id, requirement_id, label, is_required, status, note, created_at)
                     VALUES (?,?,?,?,?,?,?,NOW())",
                    [$companyId, $reviewId, $rr['id'], $rr['label'], $rr['is_required'] ? 1 : 0, $rr['status'], $rr['note'] ?: null]
                );
            }

            // 2) Estado + nota de la entrega. Al devolver no se asigna nota definitiva.
            Database::execute(
                "UPDATE deliverables
                 SET status = ?, feedback = ?, reviewed_at = NOW(), review_round = ?, reviewer_user_id = ?,
                     score_quality = ?, score_compliance = ?, score_punctuality = ?,
                     final_score = ?, classification = ?, evaluation_kind = ?,
                     methodology = ?, correction_due_date = COALESCE(?, correction_due_date),
                     original_due_date = COALESCE(original_due_date, due_date)
                 WHERE id = ? AND company_id = ?",
                [
                    $approved ? 'completada' : 'rechazado', $feedback ?: null, $attempt, (int)$user['id'],
                    $scores['quality'], $scores['compliance'], $scores['punctuality'],
                    $approved ? $finalScore : null, $approved ? $classKey : null,
                    $approved ? 'final' : ($provisional ? 'provisional' : null),
                    $methodology, $correctionDue ?: null, $id, $companyId,
                ]
            );

            if ($approved) {
                // 3) Completar la tarea ligada (la nota se aplica aqui, no en la entrega)
                if ((int)$del['task_id'] > 0) {
                    $linkedTask = Database::row("SELECT * FROM tasks WHERE id = ? AND company_id = ?", [(int)$del['task_id'], $companyId]);
                    if ($linkedTask && $linkedTask['status'] !== 'completada' && scoped_resource('tasks', $linkedTask['id'], true)) {
                        Database::execute(
                            "UPDATE tasks SET status = 'completada' WHERE id = ? AND company_id = ?",
                            [(int)$del['task_id'], $companyId]
                        );
                        $linkedTaskCreator = (int)$linkedTask['created_by'] ? employee_user_id((int)$linkedTask['created_by']) : 0;
                    }
                }
                // 4) Completar el objetivo ligado
                if ((int)$del['objective_id'] > 0) {
                    $linkedObjective = Database::row("SELECT * FROM objectives WHERE id = ? AND company_id = ?", [(int)$del['objective_id'], $companyId]);
                    if ($linkedObjective && $linkedObjective['status'] !== 'completado' && scoped_resource('objectives', $linkedObjective['id'], true)) {
                        Database::execute(
                            "UPDATE objectives SET status = 'completado', progress = 100 WHERE id = ? AND company_id = ?",
                            [(int)$del['objective_id'], $companyId]
                        );
                    }
                }
            }

            Database::commit();
        }
    } catch (Exception $e) {
        Database::rollback();
        $coreOk = false;
    }

    if (!$coreOk) {
        set_flash('error', 'No se pudo registrar la revisión. Vuelve a intentarlo.');
        redirect('deliverables.php');
    }

    // ---- Avisos (la revisión ya quedó guardada: un aviso fallido no la deshace) ----
    try {
        if ($linkedTask && $linkedTaskCreator && $linkedTaskCreator !== (int)$user['id'] && $linkedTaskCreator !== $empUser) {
            create_notification($linkedTaskCreator, 'Tarea completada', 'La tarea "' . $linkedTask['title'] . '" fue completada al aprobar su entrega.', 'check');
        }
        if ($linkedObjective) {
            notify_objective_completed_to_manager($linkedObjective);
        }
        if ($empUser && $empUser !== (int)$user['id']) {
            if ($approved) {
                $m = score_motivation((float)$finalScore, 'entrega');
                $notif = [
                    'title' => $m['title'],
                    'body'  => 'Tu entrega "' . $del['title'] . '" fue APROBADA con nota '
                        . number_format((float)$finalScore, 1, ',', '.') . '/100 ('
                        . deliverable_classification_label($classKey) . ').'
                        . ($feedback ? ' Revisor: ' . $feedback : ''),
                ];
                create_notification($empUser, $notif['title'], $notif['body'], 'check');
            } else {
                $notif = ['title' => 'Entrega devuelta para corrección', 'body' => 'Tu entrega "' . $del['title'] . '" fue devuelta para corrección. Puedes volver a entregarla cuando la mejores. Sugerencia del revisor: ' . $feedback];
                create_notification($empUser, $notif['title'], $notif['body'], 'target');
            }
        }
    } catch (Exception $e) {
        // un aviso fallido no invalida la revision
    }

    audit('deliverable.review', 'entrega #' . $id . ' ' . $decision
        . ($approved ? ' nota ' . number_format((float)$finalScore, 1, ',', '.') . ' (' . deliverable_classification_label($classKey) . ')' : ' revision #' . $attempt));

    if ($approved) {
        set_flash('success', 'Entrega aprobada con nota ' . number_format((float)$finalScore, 1, ',', '.')
            . '/100 (' . deliverable_classification_label($classKey) . '): la asignación quedó completada.');
    } else {
        set_flash('success', 'Entrega devuelta para corrección (revisión #' . $attempt . '). El empleado podrá volver a entregarla; no se asigna nota por ahora.');
    }
    redirect('deliverables.php');
}

redirect('deliverables.php');
