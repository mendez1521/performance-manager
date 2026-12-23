<?php
require_once __DIR__.'/../includes/boot.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
require_csrf();
$company = current_company_id();
$action = (string)($_POST['action'] ?? '');
function continuous_flash(string $kind,string $es,string $en,string $fr):void { set_flash($kind,match(app_locale()){'es'=>$es,'fr'=>$fr,default=>$en}); }
function continuous_error(string $es,string $en,string $fr):string { return match(app_locale()){'es'=>$es,'fr'=>$fr,default=>$en}; }
try {
    if (!Database::tableExists('continuous_deliverables') || !Database::tableExists('continuous_deliverable_tasks')) {
        throw new DomainException(continuous_error('Primero instala la actualización de entregables continuos.','Install the ongoing deliverables update first.','Installez d’abord la mise à jour des livrables continus.'));
    }
    if ($action === 'create') {
        require_permission('entregables.crear');
        if (!company_wide_scope()) throw new DomainException(continuous_error('Solo la dirección puede definir el entregable principal.','Only company leadership can define the main deliverable.','Seule la direction peut définir le livrable principal.'));
        $employee = (int)($_POST['employee_id'] ?? 0);
        $title = trim((string)($_POST['title'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        if (!$employee || !$title || mb_strlen($title) > 150) throw new DomainException(continuous_error('Selecciona una persona y escribe un título válido.','Select a person and enter a valid title.','Sélectionnez une personne et saisissez un titre valide.'));
        $assignment = assignment_for_work($employee);
        if (!$assignment) throw new DomainException(continuous_error('La persona necesita una asignación vigente.','This person needs an active assignment.','Cette personne doit avoir une affectation active.'));
        if (Database::value('SELECT id FROM continuous_deliverables WHERE company_id=? AND employee_id=?',[$company,$employee])) throw new DomainException(continuous_error('Esta persona ya tiene un entregable principal.','This person already has a main deliverable.','Cette personne a déjà un livrable principal.'));
        Database::execute('INSERT INTO continuous_deliverables (company_id,employee_id,assignment_id,title,description,created_by) VALUES (?,?,?,?,?,?)',[$company,$employee,(int)$assignment['id'],$title,$description,(int)current_user()['id']]);
        audit('continuous_deliverable.create',$title);
        continuous_flash('success','Entregable principal creado. Ahora puedes crear tareas y objetivos aquí mismo.','Main deliverable created. You can now create tasks and objectives here.','Livrable principal créé. Vous pouvez maintenant créer des tâches et des objectifs ici.');
    } elseif ($action === 'set_active') {
        require_permission('entregables.crear');
        $parentId=(int)($_POST['parent_id']??0);
        $active=(int)($_POST['is_active']??-1);
        $parent=Database::row('SELECT * FROM continuous_deliverables WHERE id=? AND company_id=?',[$parentId,$company]);
        if(!$parent||!in_array($active,[0,1],true))throw new DomainException(continuous_error('Entregable no válido.','Invalid deliverable.','Livrable non valide.'));
        if(!company_wide_scope()&&(!$parent['assignment_id']||!can_evaluate_assignment((int)$parent['assignment_id'])))throw new DomainException(continuous_error('No puedes modificar este entregable.','You cannot change this deliverable.','Vous ne pouvez pas modifier ce livrable.'));
        Database::execute('UPDATE continuous_deliverables SET is_active=? WHERE id=? AND company_id=?',[$active,$parentId,$company]);
        audit($active?'continuous_deliverable.reactivate':'continuous_deliverable.deactivate','#'.$parentId);
        $active?continuous_flash('success','Entregable reactivado.','Deliverable reactivated.','Livrable réactivé.'):continuous_flash('success','Entregable retirado de la vista del empleado. Su historial se conserva.','Deliverable removed from the employee view. Its history is preserved.','Livrable retiré de la vue de l’employé. Son historique est conservé.');
    } elseif ($action === 'link') {
        require_permission('tareas.crear');
        if (!(bool)Database::value("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='continuous_deliverable_tasks' AND column_name='is_required'")) throw new DomainException(continuous_error('Instala primero la actualización de asignaciones múltiples.','Install the assignment groups database update first.','Installez d’abord la mise à jour des affectations multiples.'));
        $parentId = (int)($_POST['parent_id'] ?? 0);
        $taskId = (int)($_POST['task_id'] ?? 0);
        $parent = Database::row('SELECT * FROM continuous_deliverables WHERE id=? AND company_id=? AND is_active=1',[$parentId,$company]);
        $task = Database::row('SELECT * FROM tasks WHERE id=? AND company_id=?',[$taskId,$company]);
        if (!$parent || !$task || !(int)$task['assignee_id']) throw new DomainException(continuous_error('Elige una tarea asignada a una persona.','Choose a task assigned to a person.','Choisissez une tâche attribuée à une personne.'));
        if (!company_wide_scope() && (!can('tareas.crear') || !$parent['assignment_id'] || !can_evaluate_assignment((int)$parent['assignment_id']))) throw new DomainException(continuous_error('No puedes asignar tareas en este contexto.','You cannot assign tasks in this context.','Vous ne pouvez pas attribuer de tâches dans ce contexte.'));
        $parentAssignment=employee_assignment((int)$parent['assignment_id']);
        assignment_for_work((int)$task['assignee_id'],(int)($task['assignment_id']??0),company_wide_scope()?0:(int)($parentAssignment['department_id']??0));
        $required=(int)($_POST['is_required']??1);
        if(!in_array($required,[0,1],true))throw new DomainException(continuous_error('Tipo de asignación no válido.','Invalid assignment type.','Type d’affectation non valide.'));
        Database::execute('INSERT INTO continuous_deliverable_tasks (company_id,continuous_deliverable_id,task_id,is_required,linked_by) VALUES (?,?,?,?,?)',[$company,$parentId,$taskId,$required,(int)current_user()['id']]);
        audit('continuous_deliverable.link','#'.$parentId.' task #'.$taskId);
        continuous_flash('success','Tarea añadida al entregable principal. Su evidencia y revisión se conservan por separado.','Task added to the main deliverable. Its evidence and review remain separate.','Tâche ajoutée au livrable principal. Ses justificatifs et son examen restent distincts.');
    } else { throw new DomainException(continuous_error('Acción no válida.','Invalid action.','Action non valide.')); }
} catch (DomainException $e) { set_flash('error',$e->getMessage()); }
catch (Throwable $e) { continuous_flash('error','No se pudo guardar el cambio. Revisa que la actualización de base de datos esté instalada.','Could not save the change. Check that the database update is installed.','Impossible d’enregistrer la modification. Vérifiez que la mise à jour de la base de données est installée.'); }
redirect('continuous-deliverables.php#work');
