<?php
require_once __DIR__.'/../includes/boot.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
require_csrf();
$company=current_company_id();
$parentId=(int)($_POST['parent_id']??0);
$action=(string)($_POST['action']??'');
function continuous_work_message(string $kind,string $es,string $en,string $fr):void {
    set_flash($kind,match(app_locale()){'es'=>$es,'fr'=>$fr,default=>$en});
}
function continuous_work_error(string $es,string $en,string $fr):string { return match(app_locale()){'es'=>$es,'fr'=>$fr,default=>$en}; }
function continuous_work_date(string $value):?string {
    if($value==='')return null;
    $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
    if(!$date||$date->format('Y-m-d')!==$value)throw new DomainException(continuous_work_error('Escribe una fecha límite válida.','Enter a valid due date.','Saisissez une échéance valide.'));
    return $value;
}
try {
    if(!Database::tableExists('continuous_deliverables')||!Database::tableExists('continuous_deliverable_tasks'))throw new DomainException(continuous_work_error('Instala primero la actualización de entregables continuos.','Install the ongoing deliverables database update first.','Installez d’abord la mise à jour des livrables continus.'));
    $parent=Database::row('SELECT * FROM continuous_deliverables WHERE id=? AND company_id=? AND is_active=1',[$parentId,$company]);
    if(!$parent)throw new DomainException(continuous_work_error('Este entregable continuo ya no está disponible.','This ongoing deliverable is no longer available.','Ce livrable continu n’est plus disponible.'));
    $permission=match($action){'create_task'=>'tareas.crear','set_requirement'=>'tareas.editar',default=>'objetivos.crear'};
    if(!in_array($action,['create_task','create_objective','link_objective','set_requirement'],true)||!can($permission)||(!company_wide_scope()&&(!$parent['assignment_id']||!can_evaluate_assignment((int)$parent['assignment_id']))))throw new DomainException(continuous_work_error('No puedes asignar trabajo en este contexto.','You cannot assign work in this context.','Vous ne pouvez pas attribuer de travail dans ce contexte.'));
    $assignment=assignment_for_work((int)$parent['employee_id'],(int)$parent['assignment_id']);
    $requiredReady=(bool)Database::value("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='continuous_deliverable_tasks' AND column_name='is_required'");
    if($action==='set_requirement'){
        if(!$requiredReady)throw new DomainException(continuous_work_error('Instala primero la actualización de asignaciones múltiples.','Install the assignment groups database update first.','Installez d’abord la mise à jour des affectations multiples.'));
        $taskId=(int)($_POST['task_id']??0);
        $required=(int)($_POST['is_required']??1);
        if(!in_array($required,[0,1],true)||!Database::value('SELECT cdt.id FROM continuous_deliverable_tasks cdt JOIN tasks t ON t.id=cdt.task_id AND t.company_id=cdt.company_id WHERE cdt.company_id=? AND cdt.continuous_deliverable_id=? AND cdt.task_id=?',[$company,$parentId,$taskId]))throw new DomainException('Invalid task.');
        Database::execute('UPDATE continuous_deliverable_tasks SET is_required=? WHERE company_id=? AND continuous_deliverable_id=? AND task_id=?',[$required,$company,$parentId,$taskId]);
        audit('continuous_deliverable.requirement','#'.$taskId.' required '.$required);
        continuous_work_message('success','Tipo de asignación actualizado.','Assignment type updated.','Type d’affectation mis à jour.');
    }elseif($action==='create_task'){
        $title=trim((string)($_POST['title']??''));
        $description=trim((string)($_POST['description']??''));
        $acceptance=trim((string)($_POST['acceptance_criteria']??''));
        $due=continuous_work_date(trim((string)($_POST['due_date']??'')));
        $priority=in_array($_POST['priority']??'',['alta','media','baja'],true)?$_POST['priority']:'media';
        $objectiveId=(int)($_POST['objective_id']??0);
        $assigneeId=(int)($_POST['assignee_id']??$parent['employee_id']);
        $required=(int)($_POST['is_required']??1);
        if($title===''||mb_strlen($title)>150)throw new DomainException(continuous_work_error('Escribe un título de tarea de hasta 150 caracteres.','Enter a task title of up to 150 characters.','Saisissez un titre de tâche de 150 caractères maximum.'));
        if($assigneeId<=0)throw new DomainException(continuous_work_error('Elige a la persona responsable de la tarea.','Choose who is responsible for the task.','Choisissez la personne responsable de la tâche.'));
        if(!$requiredReady||!in_array($required,[0,1],true))throw new DomainException(continuous_work_error('Instala primero la actualización de asignaciones múltiples.','Install the assignment groups database update first.','Installez d’abord la mise à jour des affectations multiples.'));
        $parentDept=(int)$assignment['department_id'];
        $taskAssignment=assignment_for_work($assigneeId,0,company_wide_scope()?0:$parentDept);
        if($objectiveId){
            if(!Database::tableExists('continuous_deliverable_objectives')||!Database::value('SELECT o.id FROM continuous_deliverable_objectives cdo JOIN objectives o ON o.id=cdo.objective_id AND o.company_id=cdo.company_id WHERE cdo.company_id=? AND cdo.continuous_deliverable_id=? AND o.id=? AND o.responsible_id=?',[$company,$parentId,$objectiveId,$assigneeId]))throw new DomainException(continuous_work_error('El objetivo debe pertenecer a la persona responsable de la tarea.','The objective must belong to the person responsible for the task.','L’objectif doit appartenir à la personne responsable de la tâche.'));
        }
        Database::begin();
        $taskId=(int)Database::execute("INSERT INTO tasks (company_id,objective_id,assignee_id,created_by,title,description,acceptance_criteria,priority,status,due_date,assignment_id,created_at) VALUES (?,?,?,?,?,?,?,?,'pendiente',?,?,NOW())",[$company,$objectiveId?:null,$assigneeId,my_employee_id()?:company_top_user_id()?:null,$title,$description?:null,$acceptance?:null,$priority,$due,(int)$taskAssignment['id']]);
        Database::execute('INSERT INTO continuous_deliverable_tasks (company_id,continuous_deliverable_id,task_id,is_required,linked_by) VALUES (?,?,?,?,?)',[$company,$parentId,$taskId,$required,(int)current_user()['id']]);
        Database::commit();
        audit('continuous_deliverable.create_task','#'.$taskId.' '.$title);
        try{$recipient=employee_user_id($assigneeId);if($recipient&&$recipient!==(int)current_user()['id'])create_notification($recipient,'New task assigned','“'.$title.'” was assigned to you in an ongoing deliverable.','clipboard-list','tasks.php?task='.$taskId);}catch(Throwable $ignored){}
        continuous_work_message('success','Tarea creada y asociada al entregable.','Task created and added to the deliverable.','Tâche créée et ajoutée au livrable.');
    }else{
        if(!Database::tableExists('continuous_deliverable_objectives'))throw new DomainException(continuous_work_error('Instala primero la actualización de objetivos continuos.','Install the ongoing objectives database update first.','Installez d’abord la mise à jour des objectifs continus.'));
        if($action==='link_objective'){
            $objectiveId=(int)($_POST['objective_id']??0);
            if(!Database::value('SELECT id FROM objectives WHERE id=? AND company_id=? AND responsible_id=?',[$objectiveId,$company,(int)$parent['employee_id']]))throw new DomainException(continuous_work_error('Elige un objetivo asignado a esta persona.','Choose an objective assigned to this person.','Choisissez un objectif attribué à cette personne.'));
            Database::execute('INSERT INTO continuous_deliverable_objectives (company_id,continuous_deliverable_id,objective_id,linked_by) VALUES (?,?,?,?)',[$company,$parentId,$objectiveId,(int)current_user()['id']]);
            audit('continuous_deliverable.link_objective','#'.$parentId.' objective #'.$objectiveId);
            continuous_work_message('success','Objetivo asociado al entregable.','Objective linked to the deliverable.','Objectif lié au livrable.');
        }else{
            $title=trim((string)($_POST['title']??''));
            $description=trim((string)($_POST['description']??''));
            $due=continuous_work_date(trim((string)($_POST['due_date']??'')));
            $assigneeId=(int)($_POST['assignee_id']??$parent['employee_id']);
            if($title===''||mb_strlen($title)>150)throw new DomainException(continuous_work_error('Escribe un título de objetivo de hasta 150 caracteres.','Enter an objective title of up to 150 characters.','Saisissez un titre d’objectif de 150 caractères maximum.'));
            if($assigneeId<=0)throw new DomainException(continuous_work_error('Elige a la persona responsable del objetivo.','Choose who is responsible for the objective.','Choisissez la personne responsable de l’objectif.'));
            $objectiveAssignment=assignment_for_work($assigneeId,0,company_wide_scope()?0:(int)$assignment['department_id']);
            Database::begin();
            $objectiveId=(int)Database::execute("INSERT INTO objectives (company_id,department_id,responsible_id,title,description,progress,due_date,status,assignment_id,created_at) VALUES (?,?,?,?,?,0,?,'en_curso',?,NOW())",[$company,(int)$objectiveAssignment['department_id'],$assigneeId,$title,$description?:null,$due,(int)$objectiveAssignment['id']]);
            Database::execute('INSERT INTO continuous_deliverable_objectives (company_id,continuous_deliverable_id,objective_id,linked_by) VALUES (?,?,?,?)',[$company,$parentId,$objectiveId,(int)current_user()['id']]);
            Database::commit();
            audit('continuous_deliverable.create_objective','#'.$objectiveId.' '.$title);
            try{$recipient=employee_user_id($assigneeId);if($recipient&&$recipient!==(int)current_user()['id'])create_notification($recipient,'New objective assigned','“'.$title.'” was assigned to you in an ongoing deliverable.','target','objectives.php?objective='.$objectiveId);}catch(Throwable $ignored){}
            continuous_work_message('success','Objetivo creado y asociado al entregable.','Objective created and added to the deliverable.','Objectif créé et ajouté au livrable.');
        }
    }
}catch(DomainException $e){set_flash('error',$e->getMessage());}
catch(Throwable $e){Database::rollback();error_log('Ongoing work action failed: '.$e->getMessage());continuous_work_message('error','No se pudo guardar. Revisa los datos e inténtalo de nuevo.','Could not save. Check the details and try again.','Impossible d’enregistrer. Vérifiez les données et réessayez.');}
redirect('continuous-deliverables.php'.($parentId?'#continuous-'.$parentId:'#work'));
