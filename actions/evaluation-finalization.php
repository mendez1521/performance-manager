<?php
require_once __DIR__.'/../includes/boot.php';
require_login();
if ($_SERVER['REQUEST_METHOD']!=='POST') redirect('evaluations.php');
require_csrf(); require_permission('evaluaciones.ver','evaluations.php');
$companyId=current_company_id(); $me=(int)current_user()['id'];
$id=(int)($_POST['evaluation_id']??0); $action=(string)($_POST['action']??'');
$back='evaluation-finalization.php?id='.$id;
try {
    if (!Database::tableExists('evaluation_finalizations')) throw new InvalidArgumentException('Primero importa la actualización de cierre de evaluaciones.');
    $ev=Database::row('SELECT * FROM evaluations WHERE id=? AND company_id=?',[$id,$companyId]);
    $flow=Database::row('SELECT * FROM evaluation_finalizations WHERE evaluation_id=? AND company_id=?',[$id,$companyId]);
    if (!$ev || !$flow || !$ev['cycle_id'] || !$ev['primary_assignment_id']) throw new InvalidArgumentException('Esta evaluación no tiene una finalización de ciclo disponible.');
    $assignment=employee_assignment((int)$ev['primary_assignment_id']);
    if (!$assignment || (int)$assignment['employee_id']!==(int)$ev['employee_id']) throw new InvalidArgumentException('El contexto de la evaluación no coincide.');
    $manager=(int)$flow['manager_user_id']===$me && can('evaluaciones.editar') && (company_wide_scope() || can_evaluate_assignment((int)$assignment['id']));
    $active=active_employee_assignment();
    $employee=(int)$ev['employee_id']===my_employee_id() && $active && (int)$active['id']===(int)$assignment['id'];
    $reviewer=(($flow['reviewer_user_id'] && (int)$flow['reviewer_user_id']===$me) || (company_wide_scope() && ((int)$flow['manager_user_id']!==$me || !$flow['reviewer_user_id'])));
    if ($action==='review') {
        if (!$reviewer || $flow['status']!=='submitted') throw new InvalidArgumentException('Esta revisión superior no está disponible.');
        $decision=(string)($_POST['decision']??''); $comment=trim((string)($_POST['reviewer_comment']??''));
        if (!in_array($decision,['approved','changes_requested'],true) || mb_strlen($comment)>10000 || ($decision==='changes_requested' && $comment==='') || (!$flow['reviewer_user_id'] && (int)$flow['manager_user_id']===$me && $comment==='')) throw new InvalidArgumentException('Registra la decisión y la explicación requerida.');
        Database::execute('UPDATE evaluation_finalizations SET status=?,reviewer_comment=?,reviewed_at=NOW() WHERE evaluation_id=? AND company_id=? AND status=?',[$decision,$comment?:null,$id,$companyId,'submitted']);
        audit('evaluation.final_review','#'.$id.' '.$decision);
        try {
            $context=pm_evaluation_notice_context($ev,$companyId);
            create_notification((int)$flow['manager_user_id'],$decision==='approved'?'Evaluation approved':'Evaluation changes requested',
                $decision==='approved'?ucfirst($context).' is approved and ready to discuss.':'Changes were requested for '.$context.'. Open the evaluation to review the feedback.','clipboard-check');
        } catch(Throwable $ignored) {}
        set_flash('success',$decision==='approved'?'Revisión aprobada.':'Ajustes solicitados al responsable.');
    } elseif ($action==='meeting') {
        if (!$manager || $flow['status']!=='approved') throw new InvalidArgumentException('Primero se necesita la aprobación del nivel superior.');
        $date=(string)($_POST['meeting_on']??''); $summary=trim((string)($_POST['meeting_summary']??''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date) || !checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4)) || $date>date('Y-m-d') || $summary==='' || mb_strlen($summary)>15000) throw new InvalidArgumentException('Indica una fecha ya realizada y un resumen concreto de la reunión.');
        Database::execute("UPDATE evaluation_finalizations SET status='meeting_recorded',meeting_on=?,meeting_summary=? WHERE evaluation_id=? AND company_id=? AND status='approved'",[$date,$summary,$id,$companyId]);
        audit('evaluation.meeting','#'.$id);
        $userId=employee_user_id((int)$ev['employee_id']); if($userId) try { create_notification($userId,'Evaluation meeting recorded','Review the final discussion and submit your response.','message-square'); } catch(Throwable $ignored) {}
        set_flash('success','Reunión registrada. Falta la respuesta del empleado.');
    } elseif ($action==='respond') {
        if (!$employee || $flow['status']!=='meeting_recorded') throw new InvalidArgumentException('Esta reunión no está disponible para responder en tu contexto.');
        $comment=trim((string)($_POST['employee_comment']??''));
        if (mb_strlen($comment)>15000) throw new InvalidArgumentException('El comentario es demasiado largo.');
        Database::execute("UPDATE evaluation_finalizations SET status='employee_responded',employee_comment=?,employee_responded_at=NOW() WHERE evaluation_id=? AND company_id=? AND status='meeting_recorded'",[$comment?:null,$id,$companyId]);
        audit('evaluation.employee_response','#'.$id);
        try { create_notification((int)$flow['manager_user_id'],'Employee response recorded','The employee reviewed the final discussion and submitted a response.','message-square'); } catch(Throwable $ignored) {}
        set_flash('success','Tu respuesta quedó registrada. Confirmar recepción no significa conformidad con la nota.');
    } elseif ($action==='close') {
        if (!$manager || $flow['status']!=='employee_responded' || $ev['score']===null) throw new InvalidArgumentException('Falta la respuesta del empleado o la nota propuesta antes del cierre.');
        Database::begin();
        $locked=Database::row('SELECT status FROM evaluation_finalizations WHERE evaluation_id=? AND company_id=? FOR UPDATE',[$id,$companyId]);
        if (!$locked || $locked['status']!=='employee_responded') throw new InvalidArgumentException('El estado de la evaluación cambió. Actualiza la página.');
        Database::execute("UPDATE evaluation_finalizations SET status='closed',manager_closed_at=NOW() WHERE evaluation_id=? AND company_id=?",[$id,$companyId]);
        Database::execute("UPDATE evaluations SET status='completada',completed_at=NOW() WHERE id=? AND company_id=? AND score IS NOT NULL",[$id,$companyId]);
        Database::commit(); audit('evaluation.final_close','#'.$id);
        $userId=employee_user_id((int)$ev['employee_id']); if($userId) try {
            $period=trim((string)($ev['period']??''));
            create_notification($userId,'Evaluation completed','Your evaluation'.($period!==''?' for '.$period:'').' is complete. Open Evaluations to view the final result.','clipboard-check');
        } catch(Throwable $ignored) {}
        set_flash('success','Evaluación cerrada y resultado comunicado.');
    } elseif ($action==='development_create') {
        if (!Database::tableExists('evaluation_development_actions') || !$manager || !in_array($flow['status'],['meeting_recorded','employee_responded','closed'],true)) throw new InvalidArgumentException('Registra primero la reunión final.');
        $title=trim((string)($_POST['title']??'')); $category=(string)($_POST['category']??''); $due=(string)($_POST['due_on']??''); $owner=(int)($_POST['responsible_user_id']??0);
        $employeeUser=employee_user_id((int)$ev['employee_id']);
        if ($title==='' || mb_strlen($title)>200 || !in_array($category,['tecnica','conductual','liderazgo','resultados'],true) || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$due) || !checkdate((int)substr($due,5,2),(int)substr($due,8,2),(int)substr($due,0,4)) || $owner<=0 || !in_array($owner,[$me,$employeeUser],true)) throw new InvalidArgumentException('Revisa la acción, categoría, responsable y fecha.');
        Database::execute('INSERT INTO evaluation_development_actions (company_id,evaluation_id,assignment_id,employee_id,title,category,responsible_user_id,due_on,created_by) VALUES (?,?,?,?,?,?,?,?,?)',[$companyId,$id,$assignment['id'],$ev['employee_id'],$title,$category,$owner,$due,$me]);
        audit('evaluation.development_create','#'.$id.' '.$title);
        if ($owner!==$me) try { create_notification($owner,'New development action','A development action has been assigned to you in your evaluation.','target'); } catch(Throwable $ignored) {}
        set_flash('success','Acción de desarrollo creada.');
    } elseif ($action==='development_update') {
        if (!Database::tableExists('evaluation_development_actions')) throw new InvalidArgumentException('La actualización de desarrollo está pendiente.');
        $aid=(int)($_POST['development_id']??0); $status=(string)($_POST['status']??''); $note=trim((string)($_POST['progress_note']??''));
        $dev=Database::row('SELECT * FROM evaluation_development_actions WHERE id=? AND company_id=? AND evaluation_id=?',[$aid,$companyId,$id]);
        if (!$dev || !($manager || ((int)$dev['responsible_user_id']===$me && $employee)) || !in_array($status,['planificada','en_progreso','completada'],true) || mb_strlen($note)>10000) throw new InvalidArgumentException('No puedes actualizar esta acción o sus datos no son válidos.');
        Database::execute('UPDATE evaluation_development_actions SET status=?,progress_note=? WHERE id=? AND company_id=?',[$status,$note?:null,$aid,$companyId]);
        audit('evaluation.development_update','#'.$aid.' '.$status);
        set_flash('success','Avance de desarrollo actualizado.');
    } else throw new InvalidArgumentException('Acción no válida.');
} catch(Throwable $e) {
    Database::rollback(); set_flash('error',$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo guardar el cierre de la evaluación.');
}
redirect($back);
