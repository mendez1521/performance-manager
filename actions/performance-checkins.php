<?php
require_once __DIR__ . '/../includes/boot.php';
require_login();
if ($_SERVER['REQUEST_METHOD']!=='POST') redirect('performance-checkins.php');
require_csrf(); require_permission('objetivos.ver','performance-checkins.php');
$companyId=current_company_id(); $action=$_POST['action']??''; $cycleId=0;
try {
    if(!Database::tableExists('performance_checkins')) throw new InvalidArgumentException('Primero importa la actualización de la base de datos.');
    if($action==='create') {
        require_permission('objetivos.crear','performance-checkins.php');
        $cycleId=(int)($_POST['cycle_id']??0); $assignmentId=(int)($_POST['assignment_id']??0);
        $cycle=Database::row("SELECT * FROM performance_cycles WHERE id=? AND company_id=? AND status<>'cerrado'",[$cycleId,$companyId]);
        $a=Database::row("SELECT * FROM employee_assignments WHERE id=? AND company_id=? AND status='active' AND (start_date IS NULL OR start_date<=CURDATE()) AND (end_date IS NULL OR end_date>=CURDATE())",[$assignmentId,$companyId]);
        if(!$cycle || !$a || (int)$a['employee_id']===my_employee_id()) throw new InvalidArgumentException('El período o la asignación no está disponible.');
        if(!performance_plan_acknowledged($companyId,$cycleId,$assignmentId)) throw new InvalidArgumentException('El plan debe estar aprobado y recibido por el empleado antes de registrar el seguimiento del período.');
        require_scope(company_wide_scope() || (managed_department_id()>0 && managed_department_id()===(int)$a['department_id']));
        $held=$_POST['held_on']??''; $next=$_POST['next_date']??'';
        foreach([$held,$next] as $date) if($date && (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date) || !checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4)))) throw new InvalidArgumentException('Revisa las fechas del seguimiento.');
        if(!$held || $held<$cycle['starts_on'] || $held>$cycle['ends_on'] || ($next && $next<$held)) throw new InvalidArgumentException('La reunión debe estar dentro del período y la próxima revisión debe ser posterior.');
        $fields=[]; foreach(['achievements','obstacles','agreements','next_steps'] as $key) { $fields[$key]=trim($_POST[$key]??''); if(mb_strlen($fields[$key])>10000) throw new InvalidArgumentException('Uno de los textos es demasiado largo.'); }
        if($fields['agreements']==='') throw new InvalidArgumentException('Escribe los acuerdos alcanzados.');
        Database::execute('INSERT INTO performance_checkins (company_id,cycle_id,assignment_id,employee_id,manager_user_id,held_on,achievements,obstacles,agreements,next_steps,next_date) VALUES (?,?,?,?,?,?,?,?,?,?,?)',[$companyId,$cycleId,$assignmentId,$a['employee_id'],current_user()['id'],$held,$fields['achievements']?:null,$fields['obstacles']?:null,$fields['agreements'],$fields['next_steps']?:null,$next?:null]);
        audit('performance_checkin.create', 'Asignación #'.$assignmentId);
        $recipient=employee_user_id((int)$a['employee_id']);
        if($recipient) try { create_notification($recipient,'New performance check-in','A performance check-in was recorded for '.date('Y-m-d', strtotime($held)).'. Review it in your plan and confirm receipt.','message-square'); } catch(Throwable $ignored) {}
    } elseif($action==='acknowledge') {
        $id=(int)($_POST['checkin_id']??0); $comment=trim($_POST['employee_comment']??'');
        $c=Database::row('SELECT id,cycle_id,assignment_id,employee_id,acknowledged_at FROM performance_checkins WHERE id=? AND company_id=?',[$id,$companyId]);
        $active=active_employee_assignment();
        if(!$c || !$active || (int)$c['employee_id']!==my_employee_id() || (int)$c['assignment_id']!==(int)$active['id'] || $c['acknowledged_at']) throw new InvalidArgumentException('Este seguimiento no está disponible en tu contexto activo.');
        if(mb_strlen($comment)>10000) throw new InvalidArgumentException('El comentario es demasiado largo.');
        Database::execute('UPDATE performance_checkins SET employee_comment=?,acknowledged_at=NOW() WHERE id=? AND company_id=? AND acknowledged_at IS NULL',[$comment?:null,$id,$companyId]);
        $cycleId=(int)$c['cycle_id']; audit('performance_checkin.read','#'.$id);
    } else throw new InvalidArgumentException('Acción no válida.');
    set_flash('success',$action==='acknowledge'?'Lectura registrada.':'Seguimiento guardado.');
} catch(Throwable $e) { set_flash('error',$e instanceof InvalidArgumentException?$e->getMessage():'No se pudo guardar el seguimiento.'); }
redirect('performance-checkins.php'.($cycleId?'?cycle='.$cycleId:''));
