<?php
/**
 * Objetivos - CRUD, estado y progreso (POST desde objectives.php).
 * Acciones: create | update | delete | set_status | set_progress
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('objectives.php');
}

require_csrf();
$action = $_POST['action'] ?? 'create';
if (empty($_POST['batch_assignment']) || $action !== 'create') assignment_action_guard('objectives');
$companyId = current_company_id();

/** Devuelve un objetivo solo si pertenece a la empresa actual. */
function _own_objective($id, $companyId) {
    return Database::row('SELECT * FROM objectives WHERE id = ? AND company_id = ?', [(int)$id, $companyId]);
}

function _planning_goal_for_department($goalId, $companyId, $departmentId) {
    if (!$goalId) return null;
    $goal = Database::row("SELECT g.id,g.department_id FROM performance_goals g JOIN performance_cycles c ON c.id=g.cycle_id AND c.company_id=g.company_id WHERE g.id=? AND g.company_id=? AND c.status<>'cerrado'", [$goalId,$companyId]);
    if (!$goal || ($goal['department_id'] !== null && (int)$goal['department_id'] !== (int)$departmentId)) throw new InvalidArgumentException('La meta superior no corresponde al departamento de la asignación.');
    return $goal;
}

switch ($action) {

    case 'create':
        require_permission('objetivos.crear', 'objectives.php');
        $title       = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $dept        = (int)($_POST['department_id'] ?? 0);
        $responsible = (int)($_POST['responsible_id'] ?? 0);
        $due         = $_POST['due_date'] ?? null;
        $status      = in_array($_POST['status'] ?? 'en_curso', ['en_curso', 'en_riesgo', 'completado', 'pendiente'], true) ? $_POST['status'] : 'en_curso';
        $planningReady = Database::tableExists('performance_goals');
        $goalId = $planningReady ? (int)($_POST['performance_goal_id'] ?? 0) : 0;
        $measure = $planningReady ? trim($_POST['success_measure'] ?? '') : '';

        if ($title === '') {
            set_flash('error', 'El título del objetivo es obligatorio.');
            redirect('objectives.php');
        }
        if (mb_strlen($measure) > 10000) { set_flash('error','La medida de éxito es demasiado larga.'); redirect('objectives.php'); }

        $objectiveCreated = false;
        try {
            $recipients = !empty($_POST['batch_assignment']) ? assignment_batch_recipients() : [$responsible];
            $assignmentIds = !empty($_POST['batch_assignment'])
                ? assignment_batch_assignments('objectives', 'responsible_id', $recipients)
                : [$responsible => (int)($_POST['resolved_assignment_id'] ?? 0)];
            $createdRecipients = [];
            Database::begin();
            foreach ($recipients as $recipientId) {
                $assignmentId = $assignmentIds[$recipientId] ?: null;
                $assignment = $assignmentId ? employee_assignment($assignmentId) : null;
                $recipientDept = $assignment ? (int)$assignment['department_id'] : $dept;
                if ($goalId) _planning_goal_for_department($goalId,$companyId,$recipientDept);
                $newId = (int)Database::execute($planningReady
                    ? "INSERT INTO objectives (company_id,department_id,responsible_id,title,description,progress,due_date,status,assignment_id,performance_goal_id,success_measure,created_at) VALUES (?,?,?,?,?,0,?,?,?,?,?,NOW())"
                    : "INSERT INTO objectives (company_id,department_id,responsible_id,title,description,progress,due_date,status,assignment_id,created_at) VALUES (?,?,?,?,?,0,?,?,?,NOW())",
                    $planningReady
                    ? [$companyId,$recipientDept?:null,$recipientId?:null,$title,$description,$due?:null,$status,$assignmentId,$goalId?:null,$measure?:null]
                    : [$companyId,$recipientDept?:null,$recipientId?:null,$title,$description,$due?:null,$status,$assignmentId]);
                audit('objective.create', '#' . $newId . ' ' . $title);
                $createdRecipients[] = [$recipientId, $newId];
            }
            Database::commit();
            try {
                foreach ($createdRecipients as [$recipientId, $newId]) {
                    $recipientUser = $recipientId ? employee_user_id($recipientId) : 0;
                    if ($recipientUser && $recipientUser !== (int)current_user()['id']) {
                        create_notification($recipientUser, 'Nuevo objetivo asignado',
                            'Se te asignó el objetivo "' . $title . '".' . ($due ? ' Fecha límite: ' . fecha($due, 'd M Y') . '.' : ''), 'target', 'objectives.php?objective=' . $newId);
                    }
                }
            } catch (Throwable $ignored) { /* La asignación ya se guardó. */ }
            set_flash('success', count($recipients) === 1 ? 'Objetivo creado correctamente.' : count($recipients) . ' objetivos asignados, uno por miembro.');
            $objectiveCreated = true;
        } catch (Throwable $e) {
            Database::rollback();
            set_flash('error', $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo crear el objetivo.');
        }
        redirect($objectiveCreated ? 'assigned-work.php?type=objectives' : 'objectives.php');
        break;

    case 'update':
        require_permission('objetivos.editar', 'objectives.php');
        $id = (int)($_POST['objective_id'] ?? $_POST['id'] ?? 0);
        if (!_own_objective($id, $companyId)) {
            set_flash('error', 'El objetivo no existe o no pertenece a tu empresa.');
            redirect('objectives.php');
        }
        $title       = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $dept        = (int)($_POST['department_id'] ?? 0);
        $responsible = (int)($_POST['responsible_id'] ?? 0);
        $due         = $_POST['due_date'] ?? null;
        $planningReady = Database::tableExists('performance_goals');
        $goalId = $planningReady ? (int)($_POST['performance_goal_id'] ?? 0) : 0;
        $measure = $planningReady ? trim($_POST['success_measure'] ?? '') : '';

        if ($title === '') {
            set_flash('error', 'El título del objetivo es obligatorio.');
            redirect('objectives.php');
        }

        try {
            if (mb_strlen($measure)>10000) throw new InvalidArgumentException('La medida de éxito es demasiado larga.');
            if ($goalId) _planning_goal_for_department($goalId,$companyId,(int)($_POST['department_id'] ?? 0));
            Database::execute(
                "UPDATE objectives SET title=?,description=?,department_id=?,responsible_id=?,due_date=?,assignment_id=?" . ($planningReady ? ",performance_goal_id=?,success_measure=?" : "") . " WHERE id=? AND company_id=?",
                array_merge([$title,$description,$dept?:null,$responsible?:null,$due?:null,$_POST['resolved_assignment_id'] ?? null],$planningReady?[$goalId?:null,$measure?:null]:[],[$id,$companyId])
            );
            audit('objective.update', '#' . $id . ' ' . $title);
            set_flash('success', 'Objetivo actualizado correctamente.');
        } catch (Exception $e) {
            set_flash('error', $e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo actualizar el objetivo.');
        }
        redirect('objectives.php');
        break;

    case 'set_status':
        require_permission('objetivos.editar', 'objectives.php');
        $id = (int)($_POST['objective_id'] ?? $_POST['id'] ?? 0);
        $status = in_array($_POST['status'] ?? '', ['en_curso', 'en_riesgo', 'completado', 'pendiente'], true) ? $_POST['status'] : '';
        if ($id <= 0 || $status === '') {
            set_flash('error', 'Datos inválidos para cambiar el estado.');
            redirect('objectives.php');
        }
        if (!_own_objective($id, $companyId)) {
            set_flash('error', 'El objetivo no existe o no pertenece a tu empresa.');
            redirect('objectives.php');
        }
        try {
            Database::execute("UPDATE objectives SET status = ? WHERE id = ? AND company_id = ?", [$status, $id, $companyId]);
            if ($status === 'en_riesgo') {
                $objU = Database::row('SELECT * FROM objectives WHERE id = ? AND company_id = ?', [$id, $companyId]);
                $resUser = (int)($objU['responsible_id'] ?? 0) ? employee_user_id((int)$objU['responsible_id']) : 0;
                if ($resUser && $resUser !== (int)current_user()['id']) {
                    create_notification($resUser, 'Objetivo en riesgo', 'El objetivo "' . $objU['title'] . '" está en riesgo de no cumplirse. Revisa el avance; estamos aquí para apoyarte a retomarlo.', 'alert-triangle');
                }
            }
            audit('objective.set_status', '#' . $id . ' -> ' . $status);
            set_flash('success', 'Estado del objetivo actualizado.');
        } catch (Exception $e) {
            set_flash('error', 'No se pudo actualizar el estado.');
        }
        redirect('objectives.php');
        break;

    case 'set_progress':
        $id = (int)($_POST['objective_id'] ?? $_POST['id'] ?? 0);
        $progress = (float)($_POST['progress'] ?? 0);
        $progress = max(0, min(100, $progress));
        if ($id <= 0) {
            set_flash('error', 'Datos inválidos para actualizar el progreso.');
            redirect('objectives.php');
        }
        $objective = _own_objective($id, $companyId);
        if (!$objective) {
            set_flash('error', 'El objetivo no existe o no pertenece a tu empresa.');
            redirect('objectives.php');
        }
        // Pueden actualizar el progreso quien tenga el permiso o el responsable del objetivo.
        $isResponsible = my_employee_id() > 0 && (int)my_employee_id() === (int)$objective['responsible_id'];
        if (!can('objetivos.editar') && !$isResponsible) {
            set_flash('error', 'No tienes permisos para actualizar el progreso.');
            redirect('objectives.php');
        }
        $returnTo = in_array($_POST['return_to'] ?? '', ['objectives.php', 'mis-asignaciones.php'], true) ? $_POST['return_to'] : 'objectives.php';
        try {
            Database::execute("UPDATE objectives SET progress = ?, status = IF(? >= 100, 'completado', status) WHERE id = ? AND company_id = ?", [$progress, $progress, $id, $companyId]);
            // Al llegar al 100% el objetivo se completa: avisar al encargado/supervisor.
            if ($progress >= 100 && $objective['status'] !== 'completado') {
                notify_objective_completed_to_manager($objective);
            }
            audit('objective.set_progress', '#' . $id . ' ' . $progress . '%');
            set_flash('success', 'Progreso actualizado.');
        } catch (Exception $e) {
            set_flash('error', 'No se pudo actualizar el progreso.');
        }
        redirect($returnTo);
        break;

    case 'delete':
        require_permission('objetivos.eliminar', 'objectives.php');
        $id = (int)($_POST['objective_id'] ?? $_POST['id'] ?? 0);
        if (!_own_objective($id, $companyId)) {
            set_flash('error', 'El objetivo no existe o no pertenece a tu empresa.');
            redirect('objectives.php');
        }
        try {
            Database::execute("DELETE FROM objectives WHERE id = ? AND company_id = ?", [$id, $companyId]);
            audit('objective.delete', '#' . $id);
            set_flash('success', 'Objetivo eliminado correctamente.');
        } catch (Exception $e) {
            set_flash('error', 'No se pudo eliminar el objetivo.');
        }
        redirect('objectives.php');
        break;

    default:
        redirect('objectives.php');
}
