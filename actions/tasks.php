<?php
/**
 * Tareas - CRUD y cambio de estado (POST desde tasks.php).
 * Acciones: create | update | set_status | delete
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();

$action = $_POST['action'] ?? 'create';
$companyId = current_company_id();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('tasks.php');
}

require_csrf();
if (empty($_POST['batch_assignment']) || ($action !== 'create')) assignment_action_guard('tasks');

// Migración idempotente de requisitos, cambios de alcance y rúbrica de evaluación.
task_eval_ensure_schema();

/** Devuelve la tarea solo si pertenece a la empresa actual (evita fugas entre empresas). */
function _own_task($id, $companyId) {
    return Database::row('SELECT * FROM tasks WHERE id = ? AND company_id = ?', [(int)$id, $companyId]);
}

/**
 * Reemplaza los requisitos de aceptación de una tarea.
 * Los requisitos vigentes son los que el empleado consulta antes de entregar y
 * los que el revisor verifica; nunca se borran los de revisiones ya cerradas
 * porque esas revisiones guardan su propia copia en el historial.
 *
 * @return array{created:int,updated:int,removed:int}
 */
function _save_task_requirements($taskId, $companyId, $labels, $descs, $requiredFlags, $evidence, $keepIds = [])
{
    $keep = array_map('intval', (array)$keepIds);
    $stats = ['created' => 0, 'updated' => 0, 'removed' => 0];
    $seen = [];
    $order = 0;
    foreach ($labels as $i => $label) {
        $label = trim((string)$label);
        if ($label === '') continue;
        $rid = (int)($keep[$i] ?? 0);
        $desc  = trim((string)($descs[$i] ?? '')) ?: null;
        $req   = !empty($requiredFlags[$i]) ? 1 : 0;
        $evid  = trim((string)($evidence[$i] ?? '')) ?: null;
        $order++;
        if ($rid > 0) {
            Database::execute(
                "UPDATE task_requirements SET label = ?, description = ?, is_required = ?, evidence_expected = ?, sort_order = ?
                 WHERE id = ? AND task_id = ? AND company_id = ?",
                [$label, $desc, $req, $evid, $order, $rid, $taskId, $companyId]
            );
            $seen[] = $rid;
            $stats['updated']++;
        } else {
            $newId = (int)Database::execute(
                "INSERT INTO task_requirements (company_id, task_id, label, description, is_required, evidence_expected, sort_order)
                 VALUES (?,?,?,?,?,?,?)",
                [$companyId, $taskId, $label, $desc, $req, $evid, $order]
            );
            $seen[] = $newId;
            $stats['created']++;
        }
    }
        // Los que ya no están en el formulario se desactivan conservando el historial.
        foreach (task_requirements($taskId, $companyId, true) as $old) {
        $oid = (int)$old['id'];
        if (in_array($oid, $seen, true)) continue;
        Database::execute(
            "UPDATE task_requirements SET label = CONCAT('[retirado] ', label) WHERE id = ? AND task_id = ? AND company_id = ?",
            [$oid, $taskId, $companyId]
        );
        $stats['removed']++;
    }
    return $stats;
}

/**
 * Firma legible de los requisitos para el historial: "etiqueta (indispensable)".
 * Distingue un cambio de nombre de un cambio de obligatoriedad.
 */
function _task_req_signature($labels, $flags)
{
    $out = [];
    foreach (array_values((array)$labels) as $i => $lbl) {
        $flag = isset($flags[$i]) ? $flags[$i] : '0';
        $out[] = $lbl . ' (' . ($flag === '1' ? 'indispensable' : 'opcional') . ')';
    }
    return implode(' | ', $out);
}

/** Registra un cambio de alcance o de fecha (quién, cuándo y por qué). */
function _log_task_scope_change($taskId, $companyId, $field, $old, $new, $reason, $authorizedBy = null)
{
    if ($old === $new) return;
    Database::execute(
        "INSERT INTO task_scope_changes (company_id, task_id, field_name, old_value, new_value, reason, changed_by_user_id, authorized_by_user_id)
         VALUES (?,?,?,?,?,?,?,?)",
        [
            $companyId, $taskId, $field,
            $old === null || $old === '' ? null : (string)$old,
            $new === null || $new === '' ? null : (string)$new,
            $reason ?: null,
            (int)current_user()['id'],
            $authorizedBy ?: null,
        ]
    );
}

switch ($action) {

    case 'create':
        require_permission('tareas.crear', 'tasks.php');
        $title       = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $assignee    = (int)($_POST['assignee_id'] ?? 0);
        $priority    = in_array($_POST['priority'] ?? 'media', ['alta', 'media', 'baja'], true) ? $_POST['priority'] : 'media';
        $due         = $_POST['due_date'] ?? null;
        $objective   = (int)($_POST['objective_id'] ?? 0);
        $status      = in_array($_POST['status'] ?? 'pendiente', ['pendiente', 'en_progreso', 'en_revision', 'completada'], true) ? $_POST['status'] : 'pendiente';

        if ($title === '') {
            set_flash('error', 'El título de la tarea es obligatorio.');
            redirect('tasks.php');
        }

        $taskCreated = false;
        try {
            $recipients = !empty($_POST['batch_assignment']) ? assignment_batch_recipients() : [$assignee];
            $assignmentIds = !empty($_POST['batch_assignment'])
                ? assignment_batch_assignments('tasks', 'assignee_id', $recipients)
                : [$assignee => (int)($_POST['resolved_assignment_id'] ?? 0)];
            $createdBy = my_employee_id() ?: company_top_user_id() ?: null;
            $acceptance = trim($_POST['acceptance_criteria'] ?? '') ?: null;
            $evidenceN  = trim($_POST['evidence_notes'] ?? '') ?: null;
            $created = [];
            Database::begin();
            foreach ($recipients as $recipientId) {
              $newId = (int)Database::execute(
                "INSERT INTO tasks (company_id, objective_id, assignee_id, created_by, title, description, acceptance_criteria, evidence_notes, priority, status, due_date, assignment_id, created_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW())",
                [$companyId, $objective ?: null, $recipientId ?: null, $createdBy, $title, $description, $acceptance, $evidenceN, $priority, $status, $due ?: null, $assignmentIds[$recipientId] ?: null]
            );
            _save_task_requirements(
                $newId,
                $companyId,
                (array)($_POST['req_label'] ?? []),
                (array)($_POST['req_desc'] ?? []),
                (array)($_POST['req_required'] ?? []),
                (array)($_POST['req_evidence'] ?? [])
            );
              $created[] = [$newId, $recipientId];
            }
            Database::commit();
            $nReq = count(array_filter(array_map('trim', (array)($_POST['req_label'] ?? []))));
            foreach ($created as [$newId, $recipientId]) {
              $assigneeUser = $recipientId ? employee_user_id($recipientId) : 0;
              if ($assigneeUser && $assigneeUser !== (int)current_user()['id']) {
                create_notification(
                    $assigneeUser,
                    'Nueva tarea asignada',
                    '"' . $title . '" te fue asignada.'
                    . ($due ? ' Fecha límite: ' . fecha($due, 'd M Y') : '')
                    . ($nReq ? ' Tiene ' . $nReq . ' requisito(s) de aceptación: revísalos antes de entregar.' : ''),
                    'clipboard-list',
                    'tasks.php?task=' . $newId
                );
              }
              audit('task.create', '#' . $newId . ' ' . $title);
            }
            set_flash('success', count($created) === 1 ? 'Tarea creada correctamente.' : count($created) . ' tareas asignadas, una por miembro.');
            $taskCreated = true;
        } catch (Throwable $e) {
            Database::rollback();
            set_flash('error', $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo crear la tarea.');
        }
        redirect($taskCreated ? 'assigned-work.php?type=tasks' : 'tasks.php');
        break;

    case 'update':
        require_permission('tareas.editar', 'tasks.php');
        $id = (int)($_POST['task_id'] ?? $_POST['id'] ?? 0);
        $task = _own_task($id, $companyId);
        if (!$task) {
            set_flash('error', 'La tarea no existe o no pertenece a tu empresa.');
            redirect('tasks.php');
        }
        $title       = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $assignee    = (int)($_POST['assignee_id'] ?? 0);
        $priority    = in_array($_POST['priority'] ?? 'media', ['alta', 'media', 'baja'], true) ? $_POST['priority'] : 'media';
        $due         = $_POST['due_date'] ?? null;
        $objective   = (int)($_POST['objective_id'] ?? 0);
        $acceptance  = trim($_POST['acceptance_criteria'] ?? '') ?: null;
        $evidenceN   = trim($_POST['evidence_notes'] ?? '') ?: null;

        if ($title === '') {
            set_flash('error', 'El título de la tarea es obligatorio.');
            redirect('tasks.php');
        }

        $oldDue        = ($task['due_date'] ?: null);
        $newDue        = ($due ?: null);
        $oldAcceptance = ($task['acceptance_criteria'] ?? '') ?: null;
        $oldEvidence   = ($task['evidence_notes'] ?? '') ?: null;
        $oldReqs       = task_requirements($id, $companyId);
        $oldReqLabels  = [];
        $oldReqFlags   = [];
        foreach ($oldReqs as $r) {
            $oldReqLabels[] = trim((string)$r['label']);
            $oldReqFlags[]  = (int)$r['is_required'] === 1 ? '1' : '0';
        }
        $oldReqSig = implode('|', $oldReqLabels);
        $oldReqFlagSig = implode('|', $oldReqFlags);

        // Firma de lo que llega por formulario (los arrays vienen indexados por fila).
        $postedReqLabels = [];
        $postedReqFlags  = [];
        foreach ((array)($_POST['req_label'] ?? []) as $idx => $lbl) {
            $lbl = trim((string)$lbl);
            if ($lbl === '') continue;
            $postedReqLabels[] = $lbl;
            $postedReqFlags[]  = !empty($_POST['req_required'][$idx]) ? '1' : '0';
        }
        $newReqSig = implode('|', $postedReqLabels);
        $newReqFlagSig = implode('|', $postedReqFlags);

        // Si cambia el alcance o la fecha, exige el motivo: así el cambio queda
        // registrado y no se aplica en silencio a evaluaciones ya cerradas.
        // Los requisitos también cuentan: cambiarlos sin motivo sería exigir
        // (o quitar) trabajo sin dejar constancia.
        $scopeChanged = ($oldDue !== $newDue)
            || ($oldAcceptance !== $acceptance)
            || ($oldEvidence !== $evidenceN)
            || ($oldReqSig !== $newReqSig)
            || ($oldReqFlagSig !== $newReqFlagSig);
        $reason = trim($_POST['scope_reason'] ?? '');
        if ($scopeChanged && $reason === '') {
            set_flash('error', 'Al cambiar el alcance o la fecha de la tarea debes indicar el motivo del cambio.');
            redirect('tasks.php#task-' . $id);
        }

        try {
            Database::begin();
            Database::execute(
                "UPDATE tasks
                 SET title = ?, description = ?, acceptance_criteria = ?, evidence_notes = ?,
                     assignee_id = ?, priority = ?, due_date = ?, objective_id = ?, assignment_id = ?
                 WHERE id = ? AND company_id = ?",
                [$title, $description, $acceptance, $evidenceN, $assignee ?: null, $priority, $newDue, $objective ?: null, $_POST['resolved_assignment_id'], $id, $companyId]
            );

            $reqStats = _save_task_requirements(
                $id,
                $companyId,
                (array)($_POST['req_label'] ?? []),
                (array)($_POST['req_desc'] ?? []),
                (array)($_POST['req_required'] ?? []),
                (array)($_POST['req_evidence'] ?? []),
                (array)($_POST['req_id'] ?? [])
            );


            // Registro de cambios (no retroactivo: solo documenta lo ocurrido).
            if ($oldDue !== $newDue) {
                _log_task_scope_change($id, $companyId, 'due_date', $oldDue, $newDue, $reason);
            }
            if ($oldAcceptance !== $acceptance) {
                _log_task_scope_change($id, $companyId, 'acceptance_criteria', $oldAcceptance, $acceptance, $reason);
            }
            if ($oldEvidence !== $evidenceN) {
                _log_task_scope_change($id, $companyId, 'evidence_notes', $oldEvidence, $evidenceN, $reason);
            }
            if ($oldReqSig !== $newReqSig || $oldReqFlagSig !== $newReqFlagSig) {
                _log_task_scope_change(
                    $id,
                    $companyId,
                    'requirements',
                    _task_req_signature($oldReqLabels, $oldReqFlags),
                    _task_req_signature($postedReqLabels, $postedReqFlags),
                    $reason
                );
            }
            Database::commit();

            $oldAssigneeUser = (int)$task['assignee_id'] ? employee_user_id((int)$task['assignee_id']) : 0;
            $newAssigneeUser  = $assignee ? employee_user_id($assignee) : 0;
            $me = (int)current_user()['id'];
            if ($assignee > 0 && $assignee !== (int)$task['assignee_id'] && $newAssigneeUser && $newAssigneeUser !== $me) {
                create_notification($newAssigneeUser, 'Nueva tarea asignada', '"' . $title . '" te fue reasignada.', 'clipboard-list', 'tasks.php?task=' . $id);
            } elseif ($oldDue !== $newDue && $newAssigneeUser && $newAssigneeUser !== $me) {
                create_notification($newAssigneeUser, 'Fecha límite actualizada', '"' . $title . '" tiene nueva fecha límite: ' . ($newDue ? fecha($newDue, 'd M Y') : 'sin fecha') . '.', 'clock', 'tasks.php?task=' . $id);
            } elseif ($oldReqSig !== $newReqSig && $newAssigneeUser && $newAssigneeUser !== $me) {
                create_notification($newAssigneeUser, 'Requisitos de la tarea actualizados', 'Revisa los requisitos de aceptación de "' . $title . '" antes de entregar.', 'clipboard-list', 'tasks.php?task=' . $id);
            }
            audit('task.update', '#' . $id . ' ' . $title . ($scopeChanged ? ' (cambio de alcance/fecha: ' . $reason . ')' : ''));
            set_flash('success', 'Tarea actualizada correctamente.');
        } catch (Exception $e) {
            Database::rollback();
            set_flash('error', 'No se pudo actualizar la tarea.');
        }
        redirect('tasks.php');
        break;

    case 'set_status':
        require_permission('tareas.editar', 'tasks.php');
        $id = (int)($_POST['task_id'] ?? $_POST['id'] ?? 0);
        $status = in_array($_POST['status'] ?? '', ['pendiente', 'en_progreso', 'en_revision', 'completada'], true) ? $_POST['status'] : '';
        if ($id <= 0 || $status === '') {
            set_flash('error', 'Datos inválidos para cambiar el estado.');
            redirect('tasks.php');
        }
        $task = _own_task($id, $companyId);
        if (!$task) {
            set_flash('error', 'La tarea no existe o no pertenece a tu empresa.');
            redirect('tasks.php');
        }
        try {
            Database::execute("UPDATE tasks SET status = ? WHERE id = ? AND company_id = ?", [$status, $id, $companyId]);
            $me = (int)current_user()['id'];
            $assigneeUser = (int)$task['assignee_id'] ? employee_user_id((int)$task['assignee_id']) : 0;
            if ($status !== $task['status']) {
                $statusLabel = ['pendiente' => 'pendiente', 'en_progreso' => 'en progreso', 'en_revision' => 'en revisión', 'completada' => 'completada'][$status] ?? $status;
                if ($assigneeUser && $assigneeUser !== $me) {
                    create_notification($assigneeUser, 'Cambio de estado', 'Tu tarea "' . $task['title'] . '" cambió a: ' . $statusLabel . '.', $status === 'completada' ? 'check' : 'trending-up');
                }
                $creatorUser = (int)$task['created_by'] ? employee_user_id((int)$task['created_by']) : 0;
                if ($creatorUser && $creatorUser !== $me && $creatorUser !== $assigneeUser) {
                    create_notification($creatorUser, 'Tarea ' . $statusLabel, 'La tarea "' . $task['title'] . '" está ' . $statusLabel . '.', 'target');
                }
            }
            audit('task.set_status', '#' . $id . ' -> ' . $status);
            set_flash('success', 'Estado de la tarea actualizado.');
        } catch (Exception $e) {
            set_flash('error', 'No se pudo actualizar el estado.');
        }
        redirect('tasks.php');
        break;

    case 'delete':
        require_permission('tareas.eliminar', 'tasks.php');
        $id = (int)($_POST['task_id'] ?? $_POST['id'] ?? 0);
        $task = _own_task($id, $companyId);
        if (!$task) {
            set_flash('error', 'La tarea no existe o no pertenece a tu empresa.');
            redirect('tasks.php');
        }
        try {
            Database::execute("DELETE FROM tasks WHERE id = ? AND company_id = ?", [$id, $companyId]);
            $assigneeUser = (int)$task['assignee_id'] ? employee_user_id((int)$task['assignee_id']) : 0;
            if ($assigneeUser && $assigneeUser !== (int)current_user()['id']) {
                create_notification($assigneeUser, 'Tarea eliminada', 'La tarea "' . $task['title'] . '" fue eliminada.', 'alert-triangle');
            }
            audit('task.delete', '#' . $id . ' ' . $task['title']);
            set_flash('success', 'Tarea eliminada correctamente.');
        } catch (Exception $e) {
            set_flash('error', 'No se pudo eliminar la tarea.');
        }
        redirect('tasks.php');
        break;

    default:
        redirect('tasks.php');
}
