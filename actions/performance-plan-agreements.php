<?php
require_once __DIR__.'/../includes/boot.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('performance-agreements.php');
require_csrf(); require_permission('objetivos.ver','performance-agreements.php');
$companyId=current_company_id(); $action=(string)($_POST['action']??'');
$cycleId=(int)($_POST['cycle_id']??0); $assignmentId=(int)($_POST['assignment_id']??0);
$back='performance-agreements.php'.($cycleId?'?cycle='.$cycleId:'');
try {
    if (!Database::tableExists('performance_plan_agreements')) throw new InvalidArgumentException('Primero importa la actualización del plan individual.');
    $cycle=Database::row('SELECT id,status FROM performance_cycles WHERE id=? AND company_id=?',[$cycleId,$companyId]);
    $assignment=Database::row('SELECT * FROM employee_assignments WHERE id=? AND company_id=?',[$assignmentId,$companyId]);
    if (!$cycle || !$assignment) throw new InvalidArgumentException('El período o contexto no está disponible.');
    $id=(int)($_POST['agreement_id']??0);
    if ($action==='submit') {
        require_permission('objetivos.crear','performance-agreements.php');
        if ($cycle['status']==='cerrado' || (int)$assignment['employee_id']===my_employee_id() ||
            !($assignment['status']==='active' && (empty($assignment['start_date']) || $assignment['start_date']<=date('Y-m-d')) && (empty($assignment['end_date']) || $assignment['end_date']>=date('Y-m-d')) && (company_wide_scope() || can_manage_department((int)$assignment['department_id'])))) throw new InvalidArgumentException('No puedes presentar este plan en el contexto seleccionado.');
        $summary=trim((string)($_POST['plan_summary']??'')); $measure=trim((string)($_POST['success_measures']??''));
        if ($summary==='' || $measure==='' || mb_strlen($summary)>12000 || mb_strlen($measure)>12000) throw new InvalidArgumentException('Completa el plan y cómo se comprobarán sus resultados.');
        $objectiveCount=(int)Database::value('SELECT COUNT(*) FROM objectives o JOIN performance_goals g ON g.id=o.performance_goal_id AND g.company_id=o.company_id WHERE o.company_id=? AND o.responsible_id=? AND o.assignment_id=? AND g.cycle_id=?',[$companyId,$assignment['employee_id'],$assignmentId,$cycleId]);
        if (!$objectiveCount) throw new InvalidArgumentException('Vincula al menos un objetivo individual a una meta del período antes de presentar el plan.');
        $managerId=(int)current_user()['id'];
        $managerAssignment=active_employee_assignment();
        $reviewerId=$managerAssignment && !empty($managerAssignment['supervisor_id']) ? employee_user_id((int)$managerAssignment['supervisor_id']) : 0;
        if ($reviewerId===$managerId) $reviewerId=0;
        if (!$reviewerId) $reviewerId=(int)Database::value('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE u.company_id=? AND u.id<>? AND u.is_active=1 AND r.level>=4 ORDER BY r.level DESC,u.id LIMIT 1',[$companyId,$managerId]);
        Database::begin();
        $old=Database::row('SELECT id,status FROM performance_plan_agreements WHERE company_id=? AND cycle_id=? AND assignment_id=? FOR UPDATE',[$companyId,$cycleId,$assignmentId]);
        if ($old && !in_array($old['status'],['submitted','changes_requested'],true)) throw new InvalidArgumentException('Este plan ya fue aprobado.');
        if ($old) Database::execute("UPDATE performance_plan_agreements SET plan_summary=?,success_measures=?,status='submitted',manager_user_id=?,reviewer_user_id=?,reviewer_comment=NULL,employee_comment=NULL,submitted_at=NOW(),reviewed_at=NULL,acknowledged_at=NULL WHERE id=? AND company_id=?",[$summary,$measure,$managerId,$reviewerId?:null,$old['id'],$companyId]);
        else Database::execute("INSERT INTO performance_plan_agreements (company_id,cycle_id,assignment_id,employee_id,manager_user_id,reviewer_user_id,plan_summary,success_measures,submitted_at) VALUES (?,?,?,?,?,?,?,?,NOW())",[$companyId,$cycleId,$assignmentId,$assignment['employee_id'],$managerId,$reviewerId?:null,$summary,$measure]);
        Database::commit(); audit('performance_plan.submit','Asignación #'.$assignmentId.' ciclo #'.$cycleId);
        if ($reviewerId) try { create_notification($reviewerId,'Performance plan awaiting review','Review the performance plan submitted for a team member.','clipboard-check'); } catch(Throwable $ignored) {}
        set_flash('success','Plan presentado para revisión.');
    } elseif ($action==='review') {
        $decision=(string)($_POST['decision']??''); $comment=trim((string)($_POST['reviewer_comment']??''));
        if (!in_array($decision,['approved','changes_requested'],true) || mb_strlen($comment)>10000 || ($decision==='changes_requested' && $comment==='')) throw new InvalidArgumentException('Indica la decisión y explica los ajustes solicitados.');
        Database::begin();
        $plan=Database::row('SELECT * FROM performance_plan_agreements WHERE id=? AND company_id=? AND cycle_id=? AND assignment_id=? FOR UPDATE',[$id,$companyId,$cycleId,$assignmentId]);
        if (!$plan || $plan['status']!=='submitted' || $cycle['status']==='cerrado') throw new InvalidArgumentException('El plan no está pendiente de revisión.');
        $me=(int)current_user()['id'];
        $canReview=($plan['reviewer_user_id'] && (int)$plan['reviewer_user_id']===$me) || (company_wide_scope() && ((int)$plan['manager_user_id']!==$me || (!$plan['reviewer_user_id'] && $comment!=='')));
        if (!$canReview) throw new InvalidArgumentException('La revisión corresponde al nivel superior. Si no existe otro administrador, explica la excepción en el comentario.');
        Database::execute('UPDATE performance_plan_agreements SET status=?,reviewer_comment=?,reviewed_at=NOW() WHERE id=? AND company_id=?',[$decision,$comment?:null,$id,$companyId]);
        Database::commit(); audit('performance_plan.review','#'.$id.' '.$decision);
        try { create_notification((int)$plan['manager_user_id'],$decision==='approved'?'Performance plan approved':'Performance plan changes requested',$decision==='approved'?'The plan was approved and is now available to the employee.':'The plan needs changes. Review the reviewer’s comment.','clipboard-check'); } catch(Throwable $ignored) {}
        if ($decision==='approved') { $employeeUser=employee_user_id((int)$plan['employee_id']); if ($employeeUser) try { create_notification($employeeUser,'Your performance plan is available','Review your plan for the period and confirm receipt or leave a comment.','clipboard-check'); } catch(Throwable $ignored) {} }
        set_flash('success',$decision==='approved'?'Plan aprobado.':'Ajustes solicitados al responsable.');
    } elseif ($action==='acknowledge') {
        $comment=trim((string)($_POST['employee_comment']??''));
        if (mb_strlen($comment)>10000) throw new InvalidArgumentException('El comentario es demasiado largo.');
        Database::begin();
        $plan=Database::row('SELECT * FROM performance_plan_agreements WHERE id=? AND company_id=? AND cycle_id=? AND assignment_id=? FOR UPDATE',[$id,$companyId,$cycleId,$assignmentId]);
        $active=active_employee_assignment();
        if (!$plan || $plan['status']!=='approved' || (int)$plan['employee_id']!==my_employee_id() || !$active || (int)$active['id']!==$assignmentId) throw new InvalidArgumentException('Este plan no está disponible para confirmar en tu contexto activo.');
        Database::execute("UPDATE performance_plan_agreements SET status='acknowledged',employee_comment=?,acknowledged_at=NOW() WHERE id=? AND company_id=?",[$comment?:null,$id,$companyId]);
        Database::commit(); audit('performance_plan.acknowledge','#'.$id);
        try { create_notification((int)$plan['manager_user_id'],'Performance plan acknowledged','The employee confirmed receipt of the plan and may have left a comment.','clipboard-check'); } catch(Throwable $ignored) {}
        set_flash('success','Recepción registrada. Tu comentario queda visible para el responsable.');
    } else throw new InvalidArgumentException('Acción no válida.');
} catch(Throwable $e) {
    Database::rollback();
    set_flash('error',$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo actualizar el plan.');
}
redirect($back);
