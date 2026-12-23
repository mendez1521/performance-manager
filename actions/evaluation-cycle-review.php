<?php
require_once __DIR__.'/../includes/boot.php';
require_login();
if($_SERVER['REQUEST_METHOD']!=='POST') redirect('evaluations.php');
require_csrf(); require_permission('evaluaciones.editar','evaluations.php');
$companyId=current_company_id(); $id=(int)($_POST['evaluation_id']??0);
$return='evaluation-review.php?id='.$id;
try {
    if(!Database::tableExists('evaluation_cycle_reviews') || !Database::tableExists('evaluation_behavior_reviews')) throw new InvalidArgumentException('Primero importa la actualización de evaluaciones.');
    $ev=scoped_resource('evaluations',$id,true);
    if(!$ev || !$ev['cycle_id'] || !$ev['primary_assignment_id'] || $ev['status']==='completada') throw new InvalidArgumentException('Esta evaluación no está disponible para revisar.');
    if (Database::tableExists('evaluation_finalizations')) {
        $finalState=Database::value('SELECT status FROM evaluation_finalizations WHERE evaluation_id=? AND company_id=?',[$id,$companyId]);
        if ($finalState && $finalState!=='changes_requested') throw new InvalidArgumentException('La revisión está bloqueada mientras se decide la calificación propuesta.');
    }
    $cycle=Database::row("SELECT id FROM performance_cycles WHERE id=? AND company_id=? AND status<>'cerrado'",[$ev['cycle_id'],$companyId]);
    if(!$cycle) throw new InvalidArgumentException('El período ya está cerrado.');
    $assignment=employee_assignment((int)$ev['primary_assignment_id']);
    if(!$assignment || (int)$assignment['employee_id']!==(int)$ev['employee_id']) throw new InvalidArgumentException('El contexto de la evaluación no coincide con el empleado.');
    require_scope(company_wide_scope() || can_evaluate_assignment((int)$assignment['id']));
    $fields=[];
    foreach(['results_summary','behavior_summary','development_actions','manager_notes'] as $key) {
        $fields[$key]=trim($_POST[$key]??'');
        if(mb_strlen($fields[$key])>15000) throw new InvalidArgumentException('Uno de los textos es demasiado largo.');
    }
    if($fields['results_summary']==='' || $fields['behavior_summary']==='' || $fields['development_actions']==='') throw new InvalidArgumentException('Completa resultados, comportamientos y acciones de desarrollo.');
    $behaviors=Database::query("SELECT id,title,expectation FROM performance_behaviors WHERE company_id=? AND cycle_id=? AND assignment_id=? AND employee_id=? AND employee_decision='aceptado' ORDER BY id",[$companyId,$ev['cycle_id'],$assignment['id'],$ev['employee_id']]);
    $required=performance_behavior_target($companyId);
    $total=(int)Database::value('SELECT COUNT(*) FROM performance_behaviors WHERE company_id=? AND cycle_id=? AND assignment_id=? AND employee_id=?',[$companyId,$ev['cycle_id'],$assignment['id'],$ev['employee_id']]);
    if(count($behaviors)<$required || $total!==count($behaviors)) throw new InvalidArgumentException('Antes de documentar la revisión se necesitan '.$required.' comportamientos acordados y ninguna respuesta pendiente.');
    $ratings=[];
    foreach($behaviors as $b) {
        $bid=(int)$b['id']; $rating=$_POST['rating'][$bid]??''; $evidence=trim($_POST['evidence'][$bid]??'');
        if(!in_array($rating,['sobresaliente','satisfactorio','por_mejorar'],true) || $evidence==='' || mb_strlen($evidence)>10000) throw new InvalidArgumentException('Califica cada comportamiento acordado y anota un ejemplo concreto.');
        $ratings[]=['behavior'=>$b,'rating'=>$rating,'evidence'=>$evidence];
    }
    Database::begin();
    Database::execute('INSERT INTO evaluation_cycle_reviews (evaluation_id,company_id,results_summary,behavior_summary,development_actions,manager_notes,updated_by) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE results_summary=VALUES(results_summary),behavior_summary=VALUES(behavior_summary),development_actions=VALUES(development_actions),manager_notes=VALUES(manager_notes),updated_by=VALUES(updated_by)',[$id,$companyId,$fields['results_summary'],$fields['behavior_summary'],$fields['development_actions'],$fields['manager_notes']?:null,current_user()['id']]);
    Database::execute('DELETE FROM evaluation_behavior_reviews WHERE evaluation_id=?',[$id]);
    foreach($ratings as $r) {
        $b=$r['behavior'];
        Database::execute('INSERT INTO evaluation_behavior_reviews (evaluation_id,behavior_id,behavior_title,expectation_snapshot,rating,evidence) VALUES (?,?,?,?,?,?)',[$id,$b['id'],$b['title'],$b['expectation'],$r['rating'],$r['evidence']]);
    }
    Database::commit();
    audit('evaluation.cycle_review','#'.$id);
    set_flash('success','Revisión del período guardada. Ya puedes registrar la calificación final.');
} catch(Throwable $e) {
    Database::rollback();
    set_flash('error',$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo guardar la revisión.');
}
redirect($return);
