<?php
/**
 * Reaperturas de tareas vencidas.
 * Acciones: solicitar | aprobar | denegar
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();

$action = $_POST['action'] ?? '';
$companyId = current_company_id();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('tasks.php');
}
require_csrf();

/** Devuelve la tarea solo si pertenece a la empresa actual (evita fugas entre empresas). */
function _own_task($id, $companyId) {
    return Database::row('SELECT * FROM tasks WHERE id = ? AND company_id = ?', [(int)$id, $companyId]);
}

/** Determina si el usuario actual es el "jefe" que puede decidir sobre la tarea. */
function _is_task_boss($task, $companyId) {
    if (!can('tareas.editar') || !scoped_resource('tasks', $task['id'], true)) return false;
    $uid = (int)($GLOBALS['current_user']['id'] ?? 0);
    if ($uid <= 0) return false;
    // El creador de la tarea (a través de su empleado -> usuario)
    if ((int)($task['created_by'] ?? 0) > 0) {
        $creator = Database::row(
            'SELECT u.id AS user_id FROM employees e JOIN users u ON u.id = e.user_id WHERE e.id = ?',
            [(int)$task['created_by']]
        );
        if ($creator && (int)$creator['user_id'] === $uid) return true;
    }
    // El ejecutivo / superior de mayor nivel de la empresa
    if (can('tareas.ver')) {
        $top = Database::row(
            'SELECT u.id AS user_id FROM employees e JOIN users u ON u.id = e.user_id
             LEFT JOIN roles r ON r.id = u.role_id
             WHERE e.company_id = ? ORDER BY r.level DESC, e.id ASC LIMIT 1',
            [$companyId]
        );
        if ($top && (int)$top['user_id'] === $uid) return true;
    }
    return false;
}

switch ($action) {

    case 'solicitar': {
        $taskId = (int)($_POST['task_id'] ?? 0);
        $reason = trim($_POST['reason'] ?? '');
        $task = _own_task($taskId, $companyId);
        if (!$task) {
            set_flash('error', 'La tarea no existe o no pertenece a tu empresa.');
            redirect('tasks.php');
        }
        $empId = (int)my_employee_id();
        if ($empId <= 0 || (int)$task['assignee_id'] !== $empId) {
            set_flash('error', 'Solo el empleado asignado puede solicitar la reapertura.');
            redirect('tasks.php');
        }
        if ($task['status'] === 'completada' || !$task['due_date'] || $task['due_date'] >= date('Y-m-d')) {
            set_flash('error', 'Solo se puede reabrir una tarea vencida y no completada.');
            redirect('tasks.php');
        }
        if ($reason === '') {
            set_flash('error', 'Indica el motivo de la solicitud.');
            redirect('tasks.php');
        }
        // No permitir solicitud duplicada pendiente
        $dup = Database::row(
            'SELECT id FROM task_reaperturas WHERE task_id = ? AND employee_id = ? AND status IN ("pendiente","aprobada")',
            [$taskId, $empId]
        );
        if ($dup) {
            set_flash('error', 'Ya existe una solicitud para esta tarea.');
            redirect('tasks.php');
        }
        try {
            Database::execute(
                'INSERT INTO task_reaperturas (task_id, company_id, employee_id, reason, status, requested_at)
                 VALUES (?,?,?,?,?,NOW())',
                [$taskId, $companyId, $empId, $reason, 'pendiente']
            );
            audit('task_reapertura.solicitar', 'tarea #' . $taskId);
            try {
                $reviewer = !empty($task['created_by']) ? employee_user_id((int)$task['created_by']) : 0;
                if (!$reviewer) $reviewer = company_top_user_id();
                if ($reviewer && $reviewer !== (int)$GLOBALS['current_user']['id']) {
                    create_notification($reviewer, 'Task reopening requested',
                        'A reopening was requested for "' . $task['title'] . '". Open Tasks to review the request.',
                        'clipboard-list', 'tasks.php?task=' . $taskId);
                }
            } catch (Throwable $error) { error_log('Task reopening notification failed.'); }
            set_flash('success', 'Solicitud de reapertura enviada. Espera la decisión de tu superior.');
        } catch (Exception $e) {
            set_flash('error', 'No se pudo enviar la solicitud.');
        }
        redirect('tasks.php');
        break;
    }

    case 'aprobar': {
        $id = (int)($_POST['id'] ?? 0);
        $points = in_array($_POST['points'] ?? '', ['otorgar', 'quitar'], true) ? $_POST['points'] : '';
        $reap = Database::row('SELECT * FROM task_reaperturas WHERE id = ? AND company_id = ?', [$id, $companyId]);
        if (!$reap || $reap['status'] !== 'pendiente') {
            set_flash('error', 'La solicitud no existe o ya fue resuelta.');
            redirect('tasks.php');
        }
        $task = _own_task($reap['task_id'], $companyId);
        if (!$task || !_is_task_boss($task, $companyId)) {
            set_flash('error', 'No tienes permiso para aprobar esta reapertura.');
            redirect('tasks.php');
        }
        if ($points === '') {
            set_flash('error', 'Debes indicar si se otorgan o se quitan los puntos.');
            redirect('tasks.php');
        }
        try {
            Database::execute(
                'UPDATE task_reaperturas SET status = "aprobada", points = ?, reviewed_at = NOW(), reviewer_id = ?
                 WHERE id = ? AND company_id = ?',
                [$points, (int)$GLOBALS['current_user']['id'], $id, $companyId]
            );
            // Reabrir: dejar la tarea lista para completarse.
            Database::execute(
                'UPDATE tasks SET status = "pendiente" WHERE id = ? AND status = "completada" AND company_id = ?',
                [$reap['task_id'], $companyId]
            );
            audit('task_reapertura.aprobar', 'solicitud #' . $id . ' tarea #' . $reap['task_id']);
            try {
                $recipient = employee_user_id((int)$reap['employee_id']);
                if ($recipient) create_notification($recipient, 'Task reopening approved',
                    'Your reopening request for "' . $task['title'] . '" was approved. Open the task to review the decision.',
                    'check', 'tasks.php?task=' . (int)$reap['task_id']);
            } catch (Throwable $error) { error_log('Task reopening notification failed.'); }
            set_flash('success', 'Reapertura aprobada. El empleado tiene otra oportunidad.');
        } catch (Exception $e) {
            set_flash('error', 'No se pudo aprobar.');
        }
        redirect('tasks.php');
        break;
    }

    case 'denegar': {
        $id = (int)($_POST['id'] ?? 0);
        $reap = Database::row('SELECT * FROM task_reaperturas WHERE id = ? AND company_id = ?', [$id, $companyId]);
        if (!$reap || $reap['status'] !== 'pendiente') {
            set_flash('error', 'La solicitud no existe o ya fue resuelta.');
            redirect('tasks.php');
        }
        $task = _own_task($reap['task_id'], $companyId);
        if (!$task || !_is_task_boss($task, $companyId)) {
            set_flash('error', 'No tienes permiso para denegar esta reapertura.');
            redirect('tasks.php');
        }
        try {
            Database::execute(
                'UPDATE task_reaperturas SET status = "denegada", reviewed_at = NOW(), reviewer_id = ?
                 WHERE id = ? AND company_id = ?',
                [(int)$GLOBALS['current_user']['id'], $id, $companyId]
            );
            audit('task_reapertura.denegar', 'solicitud #' . $id . ' tarea #' . $reap['task_id']);
            try {
                $recipient = employee_user_id((int)$reap['employee_id']);
                if ($recipient) create_notification($recipient, 'Task reopening declined',
                    'Your reopening request for "' . $task['title'] . '" was declined. Open the task for details.',
                    'alert-triangle', 'tasks.php?task=' . (int)$reap['task_id']);
            } catch (Throwable $error) { error_log('Task reopening notification failed.'); }
            set_flash('success', 'Reapertura denegada.');
        } catch (Exception $e) {
            set_flash('error', 'No se pudo denegar.');
        }
        redirect('tasks.php');
        break;
    }

    default:
        redirect('tasks.php');
}
