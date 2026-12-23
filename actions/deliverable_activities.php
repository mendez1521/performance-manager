<?php
require_once __DIR__.'/../includes/boot.php';
require_once __DIR__.'/../includes/deliverable_activities.php';
require_login();
require_permission('entregables.crear');
if ($_SERVER['REQUEST_METHOD']!=='POST') { http_response_code(405); exit; }
require_csrf();
$id=(int)($_POST['deliverable_id']??0);
Database::begin();
try {
    $parent=scoped_resource('deliverables',$id,true);
    require_scope((bool)$parent);
    Database::row('SELECT id FROM deliverables WHERE id=? AND company_id=? FOR UPDATE',[$id,current_company_id()]);
    $parent=scoped_resource('deliverables',$id,true);
    if ($parent['task_id'] || $parent['objective_id'] || in_array($parent['status'],['entregado','aprobado','completada'],true)) throw new DomainException('Solo puedes organizar un entregable principal que aún no se haya enviado.');
    if (($_POST['action']??'')==='remove') {
        Database::execute('DELETE FROM deliverable_activities WHERE id=? AND deliverable_id=? AND company_id=?',[(int)($_POST['activity_id']??0),$id,current_company_id()]);
    } else {
        [$type,$resourceId]=array_pad(explode(':',(string)($_POST['activity']??''),2),2,0);
        link_deliverable_activity($id,$type,(int)$resourceId);
    }
    audit('deliverable.activities','#'.$id.' '.($_POST['action']??'add'));
    Database::commit(); set_flash('success','Actividades actualizadas. El porcentaje se ha recalculado.');
} catch (DomainException $e) { Database::rollback(); set_flash('error',$e->getMessage()); }
catch (Throwable $e) { Database::rollback(); set_flash('error','No se pudieron guardar las actividades.'); }
redirect('deliverable-activities.php?id='.$id);
