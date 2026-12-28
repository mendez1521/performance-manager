<?php
/**
 * Evaluaciones - CRUD, estado y calificación (POST desde evaluations.php).
 * Acciones: create | update | delete | set_status | set_score
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('evaluations.php');
}

require_csrf();
$action = $_POST['action'] ?? 'create';
$companyId = current_company_id();
$cycleReviewAvailable = Database::tableExists('evaluation_cycle_reviews') && Database::tableExists('evaluation_behavior_reviews');

// Evita un error fatal si se subió el código antes de importar la migración.
$hasCompletedAt = (int)Database::value(
    "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = ? AND table_name = 'evaluations' AND column_name = 'completed_at'",
    [DB_NAME]
) > 0;
if (!$hasCompletedAt || !Database::tableExists('evaluation_versions') || !Database::tableExists('evaluation_acknowledgements')) {
    set_flash('error', 'La actualización de evaluaciones en la base de datos está pendiente. Contacta al administrador para completarla.');
    redirect('evaluations.php');
}

if ($action === 'acknowledge') {
    $id = (int)($_POST['evaluation_id'] ?? 0);
    $employeeId = my_employee_id();
    $evaluation = Database::row('SELECT id, status, employee_id FROM evaluations WHERE id = ? AND company_id = ?', [$id, $companyId]);
    require_scope($employeeId > 0 && $evaluation && (int)$evaluation['employee_id'] === $employeeId && $evaluation['status'] === 'completada');
    Database::execute('INSERT IGNORE INTO evaluation_acknowledgements (evaluation_id, company_id, employee_id, user_id) VALUES (?,?,?,?)', [$id, $companyId, $employeeId, (int)current_user()['id']]);
    audit('evaluation.acknowledge', '#' . $id);
    set_flash('success', 'Registraste la constancia de lectura de tu evaluación.');
    redirect('evaluations.php');
}
if (empty($_POST['batch_assignment']) || $action !== 'create') assignment_action_guard('evaluations');

/** Devuelve una evaluación solo si pertenece a la empresa actual. */
function _own_evaluation($id, $companyId) {
    return Database::row('SELECT * FROM evaluations WHERE id = ? AND company_id = ?', [(int)$id, $companyId]);
}

function _record_evaluation_version($id, $companyId, $reason) {
    $snapshot = _own_evaluation($id, $companyId);
    if (!$snapshot) return;
    Database::execute('INSERT INTO evaluation_versions (company_id, evaluation_id, snapshot_json, change_reason, changed_by) VALUES (?,?,?,?,?)', [$companyId, $id, json_encode($snapshot, JSON_UNESCAPED_UNICODE), $reason, (int)current_user()['id']]);
}

function _seed_evaluation_version($id, $companyId) {
    if (!Database::value('SELECT id FROM evaluation_versions WHERE evaluation_id = ? AND company_id = ? LIMIT 1', [$id, $companyId])) {
        _record_evaluation_version($id, $companyId, 'estado_anterior');
    }
}

function _cycle_review_ready($evaluation, $companyId) {
    if (empty($evaluation['cycle_id'])) return true;
    if (!Database::tableExists('evaluation_cycle_reviews') || !Database::tableExists('evaluation_behavior_reviews')) return false;
    if (!Database::value('SELECT evaluation_id FROM evaluation_cycle_reviews WHERE evaluation_id=? AND company_id=?',[$evaluation['id'],$companyId])) return false;
    $accepted=(int)Database::value("SELECT COUNT(*) FROM performance_behaviors WHERE company_id=? AND cycle_id=? AND assignment_id=? AND employee_id=? AND employee_decision='aceptado'",[$companyId,$evaluation['cycle_id'],$evaluation['primary_assignment_id'],$evaluation['employee_id']]);
    $total=(int)Database::value('SELECT COUNT(*) FROM performance_behaviors WHERE company_id=? AND cycle_id=? AND assignment_id=? AND employee_id=?',[$companyId,$evaluation['cycle_id'],$evaluation['primary_assignment_id'],$evaluation['employee_id']]);
    if($accepted<performance_behavior_target($companyId) || $total!==$accepted) return false;
    $rated=(int)Database::value("SELECT COUNT(*) FROM evaluation_behavior_reviews br JOIN performance_behaviors b ON b.id=br.behavior_id WHERE br.evaluation_id=? AND b.company_id=? AND b.cycle_id=? AND b.assignment_id=? AND b.employee_id=? AND b.employee_decision='aceptado'",[$evaluation['id'],$companyId,$evaluation['cycle_id'],$evaluation['primary_assignment_id'],$evaluation['employee_id']]);
    return $accepted===$rated;
}

switch ($action) {

    case 'create':
        require_permission('evaluaciones.crear', 'evaluations.php');
        $employeeId  = (int)($_POST['employee_id'] ?? 0);
        $typeId      = (int)($_POST['type_id'] ?? 0);
        $period      = trim($_POST['period'] ?? '');
        $cycleId     = $cycleReviewAvailable ? (int)($_POST['cycle_id'] ?? 0) : 0;
        $evaluatorId = (int)($_POST['evaluator_id'] ?? 0);
        $status      = in_array($_POST['status'] ?? 'pendiente', ['pendiente', 'programada', 'en_progreso', 'completada'], true) ? $_POST['status'] : 'pendiente';

        if (!$employeeId && empty($_POST['batch_assignment'])) {
            set_flash('error', 'Selecciona el empleado a evaluar.');
            redirect('evaluations.php');
        }

        // Evaluador automático: jefe de departamento o RRHH (sin autoevaluación).
        if (empty($_POST['batch_assignment']) && ($evaluatorId <= 0 || $evaluatorId === $employeeId)) {
            $evaluatorId = evaluation_default_evaluator($companyId, $employeeId);
        }

        try {
            $cycle=$cycleId ? Database::row('SELECT id,name,status FROM performance_cycles WHERE id=? AND company_id=?',[$cycleId,$companyId]) : null;
            if($cycleId && !$cycle) throw new InvalidArgumentException('El ciclo seleccionado no está disponible.');
            if ($cycle && $cycle['status']==='cerrado') throw new InvalidArgumentException('El período ya está cerrado.');
            if ($cycle && Database::tableExists('performance_plan_agreements') && $cycle['status']!=='activo') throw new InvalidArgumentException('Activa el período antes de crear evaluaciones nuevas.');
            if($cycle) $period=mb_substr($cycle['name'],0,20);
            $recipients = !empty($_POST['batch_assignment']) ? assignment_batch_recipients() : [$employeeId];
            $assignmentIds = !empty($_POST['batch_assignment'])
                ? assignment_batch_assignments('evaluations', 'employee_id', $recipients)
                : [$employeeId => (int)($_POST['resolved_assignment_id'] ?? 0)];
            $createdRecipients = [];
            Database::begin();
            foreach ($recipients as $recipientId) {
                $context = !empty($_POST['batch_assignment']) && !empty($assignmentIds[$recipientId])
                    ? employee_assignment($assignmentIds[$recipientId]) : null;
                if($cycleId && empty($assignmentIds[$recipientId])) throw new InvalidArgumentException('La evaluación del ciclo requiere una asignación activa del empleado.');
                if ($cycleId && Database::tableExists('performance_plan_agreements') && !Database::value("SELECT id FROM performance_plan_agreements WHERE company_id=? AND cycle_id=? AND assignment_id=? AND employee_id=? AND status='acknowledged'",[$companyId,$cycleId,$assignmentIds[$recipientId],$recipientId])) throw new InvalidArgumentException('Antes de crear la evaluación del ciclo, presenta y revisa el plan y registra su recepción por el empleado.');
                $recipientEvaluator = !empty($_POST['batch_assignment'])
                    ? ($context && (int)($context['supervisor_id'] ?? 0) !== $recipientId && (int)($context['supervisor_id'] ?? 0) > 0
                        ? (int)$context['supervisor_id']
                        : ($context ? evaluation_default_evaluator_for_dept($companyId, (int)$context['department_id'], $recipientId) : evaluation_default_evaluator($companyId, $recipientId)))
                    : $evaluatorId;
                if ($recipientEvaluator === $recipientId) $recipientEvaluator = 0;
                if($cycleId && $status==='completada') throw new InvalidArgumentException('Primero documenta la revisión del período.');
                Database::execute($cycleReviewAvailable
                    ? "INSERT INTO evaluations (company_id,employee_id,type_id,evaluator_id,period,status,completed_at,primary_assignment_id,cycle_id) VALUES (?,?,?,?,?,?,?,?,?)"
                    : "INSERT INTO evaluations (company_id,employee_id,type_id,evaluator_id,period,status,completed_at,primary_assignment_id) VALUES (?,?,?,?,?,?,?,?)",
                    array_merge([$companyId,$recipientId,$typeId?:null,$recipientEvaluator?:null,$period?:null,$status,$status==='completada'?date('Y-m-d H:i:s'):null,$assignmentIds[$recipientId]?:null],$cycleReviewAvailable?[$cycleId?:null]:[]));
                $newId = (int)Database::getInstance()->getPdo()->lastInsertId();
                _record_evaluation_version($newId, $companyId, 'creacion');
                audit('evaluation.create', '#' . $newId . ' empleado #' . $recipientId);
                $createdRecipients[] = $recipientId;
            }
            Database::commit();
            try {
                foreach ($createdRecipients as $recipientId) {
                    $recipientUser = $recipientId ? employee_user_id($recipientId) : 0;
                    if ($recipientUser && $recipientUser !== (int)current_user()['id']) {
                        create_notification($recipientUser, 'Performance evaluation assigned',
                            'A performance evaluation has been created for you' . ($period ? ' for the period ' . $period : '') . '. Check its status in Evaluations. The score will be available when the process is complete.', 'clipboard-list');
                    }
                }
            } catch (Throwable $ignored) { /* La evaluación ya se guardó. */ }
            set_flash('success', count($recipients) === 1 ? 'Evaluación creada correctamente.' : count($recipients) . ' evaluaciones creadas, una por miembro.');
        } catch (Throwable $e) {
            Database::rollback();
            set_flash('error', $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo crear la evaluación.');
        }
        redirect('evaluations.php');
        break;

    case 'update':
        require_permission('evaluaciones.editar', 'evaluations.php');
        $id          = (int)($_POST['evaluation_id'] ?? $_POST['id'] ?? 0);
        $ev          = _own_evaluation($id, $companyId);
        if (!$ev) {
            set_flash('error', 'La evaluación no existe o no pertenece a tu empresa.');
            redirect('evaluations.php');
        }
        $employeeId  = (int)($_POST['employee_id'] ?? 0);
        $typeId      = (int)($_POST['type_id'] ?? 0);
        $period      = trim($_POST['period'] ?? '');
        $cycleId     = $cycleReviewAvailable ? (int)($_POST['cycle_id'] ?? 0) : 0;
        $evaluatorId = (int)($_POST['evaluator_id'] ?? 0);

        if (!$employeeId) {
            set_flash('error', 'Selecciona el empleado a evaluar.');
            redirect('evaluations.php');
        }

        try {
            if($cycleReviewAvailable && $ev['status']==='completada' && ($cycleId>0 || !empty($ev['cycle_id']))) throw new InvalidArgumentException('Una evaluación completada no puede vincularse ni cambiar de ciclo.');
            if (Database::tableExists('evaluation_finalizations') && Database::value('SELECT evaluation_id FROM evaluation_finalizations WHERE evaluation_id=? AND company_id=?',[$id,$companyId])) throw new InvalidArgumentException('El contexto y la persona no se pueden cambiar después de presentar la calificación.');
            $cycle=$cycleId ? Database::row("SELECT id,name,status FROM performance_cycles WHERE id=? AND company_id=?",[$cycleId,$companyId]) : null;
            if($cycleId && (!$cycle || ($cycle['status']==='cerrado' && (int)$ev['cycle_id']!==$cycleId))) throw new InvalidArgumentException('El ciclo seleccionado no está disponible.');
            if($cycleId && Database::tableExists('performance_plan_agreements') && (int)($ev['cycle_id']??0)!==$cycleId && $cycle['status']!=='activo') throw new InvalidArgumentException('Activa el período antes de vincularlo a la evaluación.');
            if($cycleId && empty($_POST['resolved_assignment_id'])) throw new InvalidArgumentException('La evaluación del ciclo requiere una asignación activa.');
            if ($cycleId && Database::tableExists('performance_plan_agreements') && ((int)($ev['cycle_id']??0)!==$cycleId || (int)$ev['employee_id']!==$employeeId || (int)$ev['primary_assignment_id']!==(int)$_POST['resolved_assignment_id']) && !Database::value("SELECT id FROM performance_plan_agreements WHERE company_id=? AND cycle_id=? AND assignment_id=? AND employee_id=? AND status='acknowledged'",[$companyId,$cycleId,(int)$_POST['resolved_assignment_id'],$employeeId])) throw new InvalidArgumentException('Antes de vincular el ciclo, el empleado debe recibir su plan aprobado.');
            if($cycle) $period=mb_substr($cycle['name'],0,20);
            Database::begin();
            _seed_evaluation_version($id, $companyId);
            if($cycleReviewAvailable && ((int)($ev['cycle_id']??0)!==$cycleId || (int)$ev['employee_id']!==$employeeId || (int)$ev['primary_assignment_id']!==(int)($_POST['resolved_assignment_id']??0))) {
                Database::execute('DELETE FROM evaluation_behavior_reviews WHERE evaluation_id=?',[$id]);
                Database::execute('DELETE FROM evaluation_cycle_reviews WHERE evaluation_id=? AND company_id=?',[$id,$companyId]);
            }
            Database::execute(
                "UPDATE evaluations
                 SET employee_id = ?, type_id = ?, evaluator_id = ?, period = ?, primary_assignment_id = ?" . ($cycleReviewAvailable ? ", cycle_id = ?" : "") . "
                 WHERE id = ? AND company_id = ?",
                array_merge([$employeeId,$typeId?:null,$evaluatorId?:null,$period?:null,$_POST['resolved_assignment_id']??null],$cycleReviewAvailable?[$cycleId?:null]:[],[$id,$companyId])
            );
            Database::execute('DELETE FROM evaluation_acknowledgements WHERE evaluation_id = ? AND company_id = ?', [$id, $companyId]);
            _record_evaluation_version($id, $companyId, 'edicion');
            Database::commit();
            audit('evaluation.update', '#' . $id);
            set_flash('success', 'Evaluación actualizada correctamente.');
        } catch (Exception $e) {
            Database::rollback();
            set_flash('error', $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo actualizar la evaluación.');
        }
        redirect('evaluations.php');
        break;

    case 'set_status':
        require_permission('evaluaciones.editar', 'evaluations.php');
        $id     = (int)($_POST['evaluation_id'] ?? $_POST['id'] ?? 0);
        $status = in_array($_POST['status'] ?? '', ['pendiente', 'programada', 'en_progreso', 'completada'], true) ? $_POST['status'] : '';
        if ($id <= 0 || $status === '') {
            set_flash('error', 'Datos inválidos para cambiar el estado.');
            redirect('evaluations.php');
        }
        $previousEvaluation = _own_evaluation($id, $companyId);
        if (!$previousEvaluation) {
            set_flash('error', 'La evaluación no existe o no pertenece a tu empresa.');
            redirect('evaluations.php');
        }
        if (Database::tableExists('evaluation_finalizations') && Database::value('SELECT evaluation_id FROM evaluation_finalizations WHERE evaluation_id=? AND company_id=?',[$id,$companyId])) { set_flash('error','Este estado se controla desde Reunión y desarrollo.'); redirect('evaluation-finalization.php?id='.$id); }
        if($status==='completada') {
            $target=_own_evaluation($id,$companyId);
            if(!empty($target['cycle_id']) && (!_cycle_review_ready($target,$companyId) || $target['score']===null)) { set_flash('error','Completa la revisión del período y registra la calificación antes de cerrar.'); redirect('evaluations.php'); }
            if (!empty($target['cycle_id']) && Database::tableExists('evaluation_finalizations')) {
                $flow=Database::row('SELECT status FROM evaluation_finalizations WHERE evaluation_id=? AND company_id=?',[$id,$companyId]);
                if ($flow && $flow['status']!=='closed') { set_flash('error','Termina la revisión superior, la reunión y la respuesta del empleado antes de cerrar.'); redirect('evaluation-finalization.php?id='.$id); }
            }
        }
        if ($status!=='completada' && Database::tableExists('evaluation_finalizations') && Database::value("SELECT evaluation_id FROM evaluation_finalizations WHERE evaluation_id=? AND company_id=? AND status='closed'",[$id,$companyId])) { set_flash('error','Una evaluación con reunión final cerrada no se puede reabrir desde aquí.'); redirect('evaluations.php'); }
        try {
            Database::begin();
            _seed_evaluation_version($id, $companyId);
            Database::execute("UPDATE evaluations SET status = ?, completed_at = CASE WHEN ? = 'completada' THEN COALESCE(completed_at, NOW()) ELSE NULL END WHERE id = ? AND company_id = ?", [$status, $status, $id, $companyId]);
            if ($status !== 'completada') Database::execute('DELETE FROM evaluation_acknowledgements WHERE evaluation_id = ? AND company_id = ?', [$id, $companyId]);
            _record_evaluation_version($id, $companyId, 'estado');
            Database::commit();
            audit('evaluation.set_status', '#' . $id . ' -> ' . $status);
            if ($status === 'en_progreso' && $previousEvaluation['status'] !== 'en_progreso') {
                $recipientUser = employee_user_id((int)$previousEvaluation['employee_id']);
                if ($recipientUser && $recipientUser !== (int)current_user()['id']) {
                    create_notification($recipientUser, 'Your evaluation is in progress',
                        'Your performance evaluation has started' . (!empty($previousEvaluation['period']) ? ' for the period '.$previousEvaluation['period'] : '') . '. Open Evaluations to check its status.', 'clipboard-list');
                }
            }
            set_flash('success', 'Estado de la evaluación actualizado.');
        } catch (Exception $e) {
            Database::rollback();
            set_flash('error', 'No se pudo actualizar el estado.');
        }
        redirect('evaluations.php');
        break;

case 'set_score':
        require_permission('evaluaciones.editar', 'evaluations.php');
        $id        = (int)($_POST['evaluation_id'] ?? $_POST['id'] ?? 0);
        $evaluator = (float)($_POST['score'] ?? 0);
        $evaluator = max(0, min(100, $evaluator));
        if ($id <= 0) {
            set_flash('error', 'Datos inválidos para registrar la calificación.');
            redirect('evaluations.php');
        }
        if (!_own_evaluation($id, $companyId)) {
            set_flash('error', 'La evaluación no existe o no pertenece a tu empresa.');
            redirect('evaluations.php');
        }
        $evaluation = _own_evaluation($id, $companyId);
        if (Database::tableExists('evaluation_finalizations') && Database::value("SELECT evaluation_id FROM evaluation_finalizations WHERE evaluation_id=? AND company_id=? AND status='closed'",[$id,$companyId])) { set_flash('error','Una evaluación con reunión final cerrada no puede recalificarse desde aquí.'); redirect('evaluations.php'); }
        if($cycleReviewAvailable && !_cycle_review_ready($evaluation,$companyId)) { set_flash('error','Primero documenta la revisión del período y califica sus comportamientos acordados.'); redirect('evaluation-review.php?id='.$id); }
        $finalizationAvailable=Database::tableExists('evaluation_finalizations') && !empty($evaluation['cycle_id']) && $evaluation['status']!=='completada';
        $existingFinalization=$finalizationAvailable?Database::row('SELECT status FROM evaluation_finalizations WHERE evaluation_id=? AND company_id=?',[$id,$companyId]):null;
        if ($existingFinalization && !in_array($existingFinalization['status'],['submitted','changes_requested'],true)) { set_flash('error','Esta calificación ya pasó a la revisión superior.'); redirect('evaluation-finalization.php?id='.$id); }
        // El puntaje final combina el cumplimiento de asignaciones (medido por
        // el sistema) con la valoración del evaluador, según weight_assignments.
        try {
            $grade = evaluation_grade($companyId, (int)$evaluation['employee_id'], $evaluator,
                !empty($evaluation['cycle_id']) ? (int)$evaluation['cycle_id'] : null,
                !empty($evaluation['cycle_id']) ? (int)$evaluation['primary_assignment_id'] : null);
            $final = $grade['final'];
            Database::begin();
            _seed_evaluation_version($id, $companyId);
            Database::execute(
                "UPDATE evaluations
                 SET score = ?, auto_score = ?, evaluator_score = ?, status = ?, completed_at = ?
                 WHERE id = ? AND company_id = ?",
                [$final, $grade['auto'], $grade['evaluator'], $finalizationAvailable?'en_progreso':'completada', $finalizationAvailable?null:date('Y-m-d H:i:s'), $id, $companyId]
            );
            $reviewerId=0;
            if ($finalizationAvailable) {
                $managerAssignment=active_employee_assignment();
                $reviewerId=$managerAssignment && !empty($managerAssignment['supervisor_id'])?employee_user_id((int)$managerAssignment['supervisor_id']):0;
                if ($reviewerId===(int)current_user()['id']) $reviewerId=0;
                if (!$reviewerId) $reviewerId=(int)Database::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE u.company_id=? AND u.id<>? AND u.is_active=1 AND r.level>=4 ORDER BY r.level DESC,u.id LIMIT 1',[$companyId,(int)current_user()['id']]);
                Database::execute("INSERT INTO evaluation_finalizations (evaluation_id,company_id,manager_user_id,reviewer_user_id,status) VALUES (?,?,?,?,'submitted') ON DUPLICATE KEY UPDATE manager_user_id=VALUES(manager_user_id),reviewer_user_id=VALUES(reviewer_user_id),status='submitted',reviewer_comment=NULL,reviewed_at=NULL",[$id,$companyId,(int)current_user()['id'],$reviewerId?:null]);
            }
            Database::execute('DELETE FROM evaluation_acknowledgements WHERE evaluation_id = ? AND company_id = ?', [$id, $companyId]);
            _record_evaluation_version($id, $companyId, 'calificacion');
            Database::commit();
            $empUser = (int)$evaluation['employee_id'] ? employee_user_id((int)$evaluation['employee_id']) : 0;
            if (!$finalizationAvailable && $empUser && $empUser !== (int)current_user()['id']) {
                $msg = score_motivation($final, 'evaluación', $evaluation['period'] ?? null);
                create_notification($empUser, $msg['title'], $msg['body'], $msg['icon'], 'evaluations.php');
            }
            if ($finalizationAvailable && $reviewerId) try { create_notification($reviewerId,'Evaluation awaiting senior review',
                ucfirst(pm_evaluation_notice_context($evaluation,$companyId)).' is ready for senior review before the employee meeting.','clipboard-check'); } catch(Throwable $ignored) {}
            audit('evaluation.set_score', '#' . $id . ' auto ' . $grade['auto'] . ' (x' . $grade['weight'] . ') + evaluador ' . $grade['evaluator'] . ' = ' . $final . '/100');
            set_flash('success', $finalizationAvailable?'Calificación propuesta. Falta la revisión superior y la reunión final.':'Calificación registrada (' . $final . '/100): asignaciones ' . $grade['auto'] . ' (x' . $grade['weight'] . ') + evaluador ' . $grade['evaluator'] . ' (x' . (100 - $grade['weight']) . ').');
        } catch (Exception $e) {
            Database::rollback();
            set_flash('error', 'No se pudo guardar la calificación.');
        }
        redirect('evaluations.php');
        break;

    case 'delete':
        require_permission('evaluaciones.eliminar', 'evaluations.php');
        $id = (int)($_POST['evaluation_id'] ?? $_POST['id'] ?? 0);
        $evaluationToDelete = _own_evaluation($id, $companyId);
        if (!$evaluationToDelete) {
            set_flash('error', 'La evaluación no existe o no pertenece a tu empresa.');
            redirect('evaluations.php');
        }
        if ($evaluationToDelete['status'] === 'completada' || $evaluationToDelete['score'] !== null) {
            set_flash('error', 'Una evaluación completada no puede eliminarse porque forma parte del historial.');
            redirect('evaluations.php');
        }
        try {
            Database::execute("DELETE FROM evaluations WHERE id = ? AND company_id = ?", [$id, $companyId]);
            audit('evaluation.delete', '#' . $id);
            set_flash('success', 'Evaluación eliminada correctamente.');
        } catch (Exception $e) {
            set_flash('error', 'No se pudo eliminar la evaluación.');
        }
        redirect('evaluations.php');
        break;

    default:
        redirect('evaluations.php');
}
