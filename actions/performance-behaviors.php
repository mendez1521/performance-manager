<?php
require_once __DIR__.'/../includes/boot.php';
require_login();
if($_SERVER['REQUEST_METHOD']!=='POST') redirect('performance-behaviors.php');
require_csrf(); require_permission('objetivos.ver','performance-behaviors.php');
$companyId=current_company_id(); $action=$_POST['action']??''; $cycleId=0;
function behavior_cycle_locked($companyId,$cycleId,$assignmentId) {
    return Database::tableExists('evaluation_cycle_reviews') && (bool)Database::value("SELECT id FROM evaluations WHERE company_id=? AND cycle_id=? AND primary_assignment_id=? AND status='completada' LIMIT 1",[$companyId,$cycleId,$assignmentId]);
}
function invalidate_behavior_reviews($companyId,$cycleId,$assignmentId) {
    if(!Database::tableExists('evaluation_cycle_reviews')) return;
    $evaluations=Database::query("SELECT id FROM evaluations WHERE company_id=? AND cycle_id=? AND primary_assignment_id=? AND status<>'completada'",[$companyId,$cycleId,$assignmentId]);
    foreach($evaluations as $ev) {
        Database::execute('DELETE FROM evaluation_behavior_reviews WHERE evaluation_id=?',[$ev['id']]);
        Database::execute('DELETE FROM evaluation_cycle_reviews WHERE evaluation_id=? AND company_id=?',[$ev['id'],$companyId]);
    }
}
try {
    if(!Database::tableExists('performance_behaviors')) throw new InvalidArgumentException('Primero importa la actualización de la base de datos.');
    if($action==='create') {
        require_permission('objetivos.crear','performance-behaviors.php');
        $cycleId=(int)($_POST['cycle_id']??0); $assignmentId=(int)($_POST['assignment_id']??0); $competencyId=(int)($_POST['competency_id']??0);
        $cycle=Database::row("SELECT id FROM performance_cycles WHERE id=? AND company_id=? AND status<>'cerrado'",[$cycleId,$companyId]);
        $assignment=Database::row("SELECT * FROM employee_assignments WHERE id=? AND company_id=? AND status='active' AND (start_date IS NULL OR start_date<=CURDATE()) AND (end_date IS NULL OR end_date>=CURDATE())",[$assignmentId,$companyId]);
        if(!$cycle || !$assignment || (int)$assignment['employee_id']===my_employee_id()) throw new InvalidArgumentException('El período o el contexto no está disponible.');
        if(!performance_plan_acknowledged($companyId,$cycleId,$assignmentId)) throw new InvalidArgumentException('El plan debe estar aprobado y recibido por el empleado antes de añadir comportamientos.');
        if(behavior_cycle_locked($companyId,$cycleId,$assignmentId)) throw new InvalidArgumentException('La evaluación final de este período ya fue cerrada.');
        require_scope(company_wide_scope() || (managed_department_id()>0 && managed_department_id()===(int)$assignment['department_id']));
        $catalog=null;
        if($competencyId) { $catalog=Database::row('SELECT id,name FROM competencies WHERE id=? AND company_id=?',[$competencyId,$companyId]); if(!$catalog) throw new InvalidArgumentException('La competencia no pertenece a esta empresa.'); }
        $title=$catalog['name']??trim($_POST['title']??''); $expectation=trim($_POST['expectation']??''); $why=trim($_POST['importance_reason']??'');
        if($title==='' || mb_strlen($title)>150 || $expectation==='' || mb_strlen($expectation)>10000 || mb_strlen($why)>10000) throw new InvalidArgumentException('Completa el nombre y una conducta observable válida.');
        if($competencyId && Database::value('SELECT id FROM performance_behaviors WHERE company_id=? AND cycle_id=? AND assignment_id=? AND competency_id=?',[$companyId,$cycleId,$assignmentId,$competencyId])) throw new InvalidArgumentException('Esta competencia ya está seleccionada para esa persona en el período.');
        Database::begin();
        Database::row('SELECT id FROM employee_assignments WHERE id=? AND company_id=? FOR UPDATE',[$assignmentId,$companyId]);
        $existing=(int)Database::value('SELECT COUNT(*) FROM performance_behaviors WHERE company_id=? AND cycle_id=? AND assignment_id=?',[$companyId,$cycleId,$assignmentId]);
        if($existing>=performance_behavior_target($companyId)) throw new InvalidArgumentException('Ya se registró la cantidad de comportamientos configurada para este empleado.');
        Database::execute('INSERT INTO performance_behaviors (company_id,cycle_id,assignment_id,employee_id,competency_id,title,expectation,importance_reason,created_by) VALUES (?,?,?,?,?,?,?,?,?)',[$companyId,$cycleId,$assignmentId,$assignment['employee_id'],$competencyId?:null,$title,$expectation,$why?:null,current_user()['id']]);
        invalidate_behavior_reviews($companyId,$cycleId,$assignmentId);
        Database::commit();
        audit('performance_behavior.create',$title);
        $recipient=employee_user_id((int)$assignment['employee_id']); if($recipient) try { create_notification($recipient,'New performance expectation','The following expectation was added: “'.$title.'”. Review it and submit your response.','target'); } catch(Throwable $ignored) {}
    } elseif($action==='update') {
        require_permission('objetivos.crear','performance-behaviors.php');
        $id=(int)($_POST['behavior_id']??0);
        $row=Database::row('SELECT b.*,a.department_id,c.status FROM performance_behaviors b JOIN employee_assignments a ON a.id=b.assignment_id AND a.company_id=b.company_id JOIN performance_cycles c ON c.id=b.cycle_id AND c.company_id=b.company_id WHERE b.id=? AND b.company_id=?',[$id,$companyId]);
        if(!$row || $row['status']==='cerrado') throw new InvalidArgumentException('Esta expectativa no está disponible para editar.');
        if(behavior_cycle_locked($companyId,$row['cycle_id'],$row['assignment_id'])) throw new InvalidArgumentException('La evaluación final de este período ya fue cerrada.');
        require_scope(company_wide_scope() || (managed_department_id()>0 && managed_department_id()===(int)$row['department_id']));
        $title=trim($_POST['title']??''); $expectation=trim($_POST['expectation']??''); $why=trim($_POST['importance_reason']??'');
        if($title==='' || mb_strlen($title)>150 || $expectation==='' || mb_strlen($expectation)>10000 || mb_strlen($why)>10000) throw new InvalidArgumentException('Completa el nombre y la conducta observable.');
        Database::begin();
        Database::execute("UPDATE performance_behaviors SET title=?,expectation=?,importance_reason=?,employee_decision='pendiente',employee_comment=NULL,responded_at=NULL WHERE id=? AND company_id=?",[$title,$expectation,$why?:null,$id,$companyId]);
        invalidate_behavior_reviews($companyId,$row['cycle_id'],$row['assignment_id']);
        Database::commit();
        $cycleId=(int)$row['cycle_id']; audit('performance_behavior.update','#'.$id);
        $recipient=employee_user_id((int)$row['employee_id']); if($recipient) try { create_notification($recipient,'Performance expectation updated','The following expectation was updated: “'.$title.'”. Review it and respond again.','target'); } catch(Throwable $ignored) {}
    } elseif($action==='respond') {
        $id=(int)($_POST['behavior_id']??0); $decision=$_POST['decision']??''; $comment=trim($_POST['employee_comment']??'');
        $row=Database::row('SELECT b.*,c.status FROM performance_behaviors b JOIN performance_cycles c ON c.id=b.cycle_id AND c.company_id=b.company_id WHERE b.id=? AND b.company_id=?',[$id,$companyId]);
        $active=active_employee_assignment();
        if(!$row || !$active || (int)$row['employee_id']!==my_employee_id() || (int)$row['assignment_id']!==(int)$active['id'] || $row['status']==='cerrado' || $row['employee_decision']==='aceptado') throw new InvalidArgumentException('Esta expectativa no está disponible en tu contexto activo.');
        if(behavior_cycle_locked($companyId,$row['cycle_id'],$row['assignment_id'])) throw new InvalidArgumentException('La evaluación final de este período ya fue cerrada.');
        if(!in_array($decision,['aceptado','revisar'],true) || mb_strlen($comment)>10000 || ($decision==='revisar' && $comment==='')) throw new InvalidArgumentException('Para solicitar un ajuste, escribe el motivo.');
        Database::begin();
        Database::execute('UPDATE performance_behaviors SET employee_decision=?,employee_comment=?,responded_at=NOW() WHERE id=? AND company_id=?',[$decision,$comment?:null,$id,$companyId]);
        invalidate_behavior_reviews($companyId,$row['cycle_id'],$row['assignment_id']);
        Database::commit();
        $cycleId=(int)$row['cycle_id']; audit('performance_behavior.respond','#'.$id.' '.$decision);
        $author=(int)$row['created_by']; if($author && $author!==(int)current_user()['id']) try { create_notification($author,'Response to performance expectation','The employee responded to “'.$row['title'].'”: '.($decision==='aceptado'?'accepted it':'requested a change').'.','message-square'); } catch(Throwable $ignored) {}
    } else throw new InvalidArgumentException('Acción no válida.');
    set_flash('success',$action==='respond'?'Respuesta registrada.':'Expectativa guardada.');
} catch(Throwable $e) { Database::rollback(); set_flash('error',$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo guardar la expectativa.'); }
redirect('performance-behaviors.php'.($cycleId?'?cycle='.$cycleId:''));
