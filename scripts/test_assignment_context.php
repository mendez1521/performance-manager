<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/boot.php';
function context_check($condition,$label) { if (!$condition) throw new RuntimeException($label); echo "PASS: $label\n"; }
$pdo=Database::getInstance()->getPdo(); $pdo->beginTransaction();
$case=$argv[1] ?? 'services'; $expected=null; $verify=null;
register_shutdown_function(function() use ($pdo,&$expected,&$verify) {
    if ($verify) {
        try { $verify(); } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); fwrite(STDERR,'FAIL: '.$e->getMessage().PHP_EOL); exit(1); }
    }
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($expected!==null) {
        if (http_response_code()!==$expected) { fwrite(STDERR,'FAIL: expected HTTP '.$expected.', got '.http_response_code().PHP_EOL); exit(1); }
        echo "\nPASS: endpoint returned HTTP $expected; fixtures rolled back\n";
    }
});
try {
 $c=(int)Database::execute("INSERT INTO companies (name,status) VALUES ('Context test','active')");
 $other=(int)Database::execute("INSERT INTO companies (name,status) VALUES ('Other test','active')");
 $adminRole=Database::value('SELECT id FROM roles WHERE level=5 LIMIT 1');
 $managerRole=Database::value('SELECT id FROM roles WHERE level=3 LIMIT 1');
 $memberRole=Database::value('SELECT id FROM roles WHERE level=0 LIMIT 1');
 $createUser=function($name,$role,$company) {
    $uid=(int)Database::execute('INSERT INTO users (company_id,role_id,name,email,password) VALUES (?,?,?,?,?)',[$company,$role,$name,uniqid('context-',true).'@example.invalid','disabled']);
    $eid=(int)Database::execute('INSERT INTO employees (company_id,user_id) VALUES (?,?)',[$company,$uid]);
    sync_primary_employee_assignment($eid,$company); return [$uid,$eid];
 };
 [$admin,$adminEmp]=$createUser('Admin',$adminRole,$c);
 [$carlos,$carlosEmp]=$createUser('Carlos',$managerRole,$c);
 [$techUser,$techEmp]=$createUser('Tech member',$memberRole,$c);
 [$projectUser,$projectEmp]=$createUser('Project member',$memberRole,$c);
 [$foreignUser,$foreignEmp]=$createUser('Foreign',$memberRole,$other);
 $tech=(int)Database::execute("INSERT INTO departments (company_id,name) VALUES (?,'Technology')",[$c]);
 $project=(int)Database::execute("INSERT INTO departments (company_id,name) VALUES (?,'Projects')",[$c]);
 $foreignDept=(int)Database::execute("INSERT INTO departments (company_id,name) VALUES (?,'Foreign')",[$other]);
 $_SESSION['user_id']=$admin;
 $primary=primary_employee_assignment($carlosEmp);
 $techAssignment=save_employee_assignment($carlosEmp,['department_id'=>$tech,'context_role'=>'department_manager','allocation_percent'=>70,'official_manager'=>1],$primary['id']);
 $projectAssignment=save_employee_assignment($carlosEmp,['department_id'=>$project,'context_role'=>'member','allocation_percent'=>30]);
 $ta=primary_employee_assignment($techEmp); save_employee_assignment($techEmp,['department_id'=>$tech],$ta['id']);
 $pa=primary_employee_assignment($projectEmp); save_employee_assignment($projectEmp,['department_id'=>$project],$pa['id']);
 $task=(int)Database::execute("INSERT INTO tasks (company_id,assignee_id,title,assignment_id) VALUES (?,?,'Tech task',?)",[$c,$techEmp,$ta['id']]);
 $hidden=(int)Database::execute("INSERT INTO tasks (company_id,assignee_id,title,assignment_id) VALUES (?,?,'Project task',?)",[$c,$projectEmp,$pa['id']]);
 $own=(int)Database::execute("INSERT INTO tasks (company_id,assignee_id,title,assignment_id) VALUES (?,?,'Own projects',?)",[$c,$carlosEmp,$projectAssignment]);
 $obj=(int)Database::execute("INSERT INTO objectives (company_id,responsible_id,department_id,title,assignment_id) VALUES (?,?,?,'Own objective',?)",[$c,$carlosEmp,$project,$projectAssignment]);
 $evaluation=(int)Database::execute("INSERT INTO evaluations (company_id,employee_id,period,primary_assignment_id) VALUES (?,?,'test',?)",[$c,$projectEmp,$pa['id']]);
 $ownEval=(int)Database::execute("INSERT INTO evaluations (company_id,employee_id,period,primary_assignment_id) VALUES (?,?,'test',?)",[$c,$carlosEmp,$techAssignment]);
 $techEval=(int)Database::execute("INSERT INTO evaluations (company_id,employee_id,period,primary_assignment_id) VALUES (?,?,'test',?)",[$c,$techEmp,$ta['id']]);
 $del=(int)Database::execute("INSERT INTO deliverables (company_id,employee_id,title,assignment_id,status) VALUES (?,?,'Project delivery',?,'entregado')",[$c,$projectEmp,$pa['id']]);
 $_SESSION['user_id']=$carlos; $_SESSION['active_assignment_id']=$techAssignment; $_SESSION['csrf_token']='test-token';
 $GLOBALS['current_user']=current_user(); $_SERVER['REQUEST_METHOD']='POST';
 $_POST=['csrf_token'=>'test-token'];
 if ($case!=='services') {
    $_SESSION['active_assignment_id']=$projectAssignment;
    $expected=403;
    switch($case) {
      case 'deliverable_activity_progress':
        $expected=null; require_once __DIR__.'/../includes/deliverable_activities.php';
        $_SESSION['user_id']=$carlos; $_SESSION['active_assignment_id']=$techAssignment;
        $parent=(int)Database::execute("INSERT INTO deliverables(company_id,employee_id,title,assignment_id,status) VALUES (?,?,'Main result',?,'pendiente')",[$c,$techEmp,$ta['id']]);
        context_check(deliverable_activity_progress($parent)['percent']===0,'Empty parent starts at zero');
        link_deliverable_activity($parent,'task',$task);
        link_deliverable_activity($parent,'task',$task);
        context_check(deliverable_activity_progress($parent)['total']===1,'Duplicate activity counted once');
        $childObj=(int)Database::execute("INSERT INTO objectives(company_id,responsible_id,department_id,title,assignment_id) VALUES (?,?,?,'Child objective',?)",[$c,$techEmp,$tech,$ta['id']]);
        link_deliverable_activity($parent,'objective',$childObj);
        Database::execute("INSERT INTO deliverables(company_id,employee_id,task_id,title,assignment_id,status) VALUES (?,?,?,'Child evidence',?,'entregado')",[$c,$techEmp,$task,$ta['id']]);
        context_check(deliverable_activity_progress($parent)['approved']===0,'Submitted evidence does not count as approved');
        Database::execute("UPDATE deliverables SET status='aprobado' WHERE company_id=? AND task_id=?",[$c,$task]);
        context_check(deliverable_activity_progress($parent)['percent']==50,'One of two approved gives 50 percent');
        Database::execute("INSERT INTO deliverables(company_id,employee_id,objective_id,title,assignment_id,status) VALUES (?,?,?,'Objective evidence',?,'aprobado')",[$c,$techEmp,$childObj,$ta['id']]);
        context_check(deliverable_activity_progress($parent)['percent']==100,'All approved gives 100 percent');
        $extra=(int)Database::execute("INSERT INTO tasks(company_id,assignee_id,title,assignment_id) VALUES (?,?,'Extra activity',?)",[$c,$techEmp,$ta['id']]);
        link_deliverable_activity($parent,'task',$extra);
        context_check(deliverable_activity_progress($parent)['percent']==66.67,'Adding activity recalculates denominator');
        Database::execute("DELETE FROM deliverable_activities WHERE company_id=? AND deliverable_id=? AND resource_type='task' AND resource_id=?",[$c,$parent,$extra]);
        context_check(deliverable_activity_progress($parent)['percent']==100,'Removing activity recalculates denominator');
        try { link_deliverable_activity($parent,'task',$hidden); throw new RuntimeException('Cross department activity accepted'); } catch (DomainException $e) { context_check(true,'Other department rejected'); }
        $nested=(int)Database::execute("INSERT INTO tasks(company_id,assignee_id,objective_id,title,assignment_id) VALUES (?,?,?,'Nested',?)",[$c,$techEmp,$childObj,$ta['id']]);
        try { link_deliverable_activity($parent,'task',$nested); throw new RuntimeException('Double count accepted'); } catch (DomainException $e) { context_check(true,'Objective and its task cannot count twice'); }
        $_SERVER['REQUEST_METHOD']='GET'; $_GET=['id'=>$parent]; $GLOBALS['current_user']=current_user();
        ob_start(); require __DIR__.'/../deliverable-activities.php'; $html=ob_get_clean();
        context_check(str_contains($html,'Agregar actividad') && str_contains($html,'Child objective'),'Activity management page renders');
        break;
      case 'work_filter_pending':
      case 'work_filter_review':
      case 'work_filter_returned':
      case 'work_filter_done':
        $expected=null;
        $status=$case==='work_filter_returned'?'rechazado':($case==='work_filter_done'?'aprobado':'entregado');
        Database::execute("INSERT INTO deliverables (company_id,employee_id,task_id,title,assignment_id,status) VALUES (?,?,?,'Filter delivery',?,?)",[$c,$techEmp,$task,$ta['id'],$status]);
        $_SESSION['user_id']=$techUser; unset($_SESSION['active_assignment_id']); $GLOBALS['current_user']=current_user();
        $_SERVER['REQUEST_METHOD']='GET'; $_GET=['view'=>$case==='work_filter_review'?'review':($case==='work_filter_done'?'done':'pending')];
        ob_start(); require __DIR__.'/../mis-asignaciones.php'; $html=ob_get_clean();
        $visible=$case!=='work_filter_pending';
        context_check(str_contains($html,'Tech task')===$visible,'Task visibility follows delivery filter: '.$case);
        context_check(str_contains($html,'Filter delivery')===$visible,'Delivery visibility follows selected filter');
        break;
      case 'progress_services':
        $expected=null; require_once __DIR__.'/../includes/work_progress.php';
        $_SESSION['user_id']=$techUser; unset($_SESSION['active_assignment_id']);
        context_check(save_personal_work_progress('task',$task,75),'Owner can save task progress');
        context_check((int)Database::value('SELECT progress FROM work_progress WHERE company_id=? AND employee_id=? AND resource_type=? AND resource_id=?',[$c,$techEmp,'task',$task])===75,'Progress is persisted');
        context_check(!save_personal_work_progress('task',$hidden,90),'Cannot change another employee progress');
        context_check(!save_personal_work_progress('task',$task,101),'Reject progress above 100');
        context_check(save_personal_work_progress('task',$task,100) && Database::value('SELECT status FROM tasks WHERE id=?',[$task])!=='completada','100 percent does not approve task');
        $_SESSION['user_id']=$carlos;
        context_check(save_personal_work_progress('objective',$obj,100) && Database::value('SELECT status FROM objectives WHERE id=?',[$obj])!=='completado','Objective progress does not bypass delivery');
        break;
      case 'department_member_view':
        $expected=null; $_SESSION['user_id']=$techUser; unset($_SESSION['active_assignment_id']);
        $GLOBALS['current_user']=current_user(); $_SERVER['REQUEST_METHOD']='GET'; $_GET=[];
        ob_start(); require __DIR__.'/../my-department.php'; $html=ob_get_clean();
        context_check(str_contains($html,'Carlos') && str_contains($html,'Tech member') && !str_contains($html,'Project member'),'Member sees own department colleagues');
        context_check(str_contains($html,'A QUIÉN REPORTO') && !str_contains($html,'actions/tasks.php') && !str_contains($html,'actions/objectives.php'),'Member sees reporting line without assignment controls');
        break;
      case 'personal_first_delivery':
        $expected=null; $_SESSION['user_id']=$techUser; unset($_SESSION['active_assignment_id']);
        $GLOBALS['current_user']=current_user(); $_SERVER['REQUEST_METHOD']='GET'; $_GET=[];
        set_error_handler(function($s,$m,$f,$l){if(error_reporting() & $s) throw new ErrorException($m,0,$s,$f,$l);});
        ob_start(); require __DIR__.'/../mis-asignaciones.php'; $html=ob_get_clean();
        context_check(str_contains($html,'Ver detalles de la tarea'),'Employee can expand task details');
        context_check(str_contains($html,'data-action="submit_task" data-id="" data-task="'.$task.'"'),'Task without prior delivery shows upload action');
        context_check(!str_contains($html,'Project task'),'Personal assignments exclude other employees work');
        break;
      case 'department_team':
        $expected=null;
        $_SERVER['REQUEST_METHOD']='GET';
        $_SESSION['active_assignment_id']=$techAssignment;
        $_GET=['employee'=>$techEmp];
        set_error_handler(function($s,$m,$f,$l){if(error_reporting() & $s) throw new ErrorException($m,0,$s,$f,$l);});
        ob_start();
        require __DIR__.'/../my-department.php';
        $html=ob_get_clean();
        context_check(str_contains($html,'Tech member') && !str_contains($html,'Project member') && !str_contains($html,'>Foreign<'),'Department shows only its members');
        context_check(str_contains($html,'actions/tasks.php') && str_contains($html,'actions/objectives.php'),'Selected member has both assignment forms');
        context_check(str_contains($html,'name="assignee_id" value="'.$techEmp.'"') && str_contains($html,'name="responsible_id" value="'.$techEmp.'"'),'Both forms target selected employee');
        context_check(substr_count($html,'name="assignment_id" value="'.$ta['id'].'"')===2,'Both forms retain department assignment');
        break;
      case 'department_outsider':
        $_SERVER['REQUEST_METHOD']='GET'; $_SESSION['active_assignment_id']=$techAssignment; $_GET=['employee'=>$projectEmp]; require __DIR__.'/../my-department.php'; break;
      case 'department_foreign':
        $_SERVER['REQUEST_METHOD']='GET'; $_SESSION['active_assignment_id']=$techAssignment; $_GET=['employee'=>$foreignEmp]; require __DIR__.'/../my-department.php'; break;
      case 'department_member_context':
        $_SERVER['REQUEST_METHOD']='GET'; $_GET=['employee'=>$projectEmp]; require __DIR__.'/../my-department.php'; break;
      case 'switch_success': $expected=null; $_POST+=['assignment_id'=>$techAssignment]; $verify=function()use($techAssignment){context_check((int)($_SESSION['active_assignment_id']??0)===$techAssignment,'POST switches owned active context');}; require __DIR__.'/../actions/switch-assignment.php'; break;
      case 'objective_create': $expected=null; $_SESSION['user_id']=$admin; $GLOBALS['current_user']=current_user(); $_POST+=['action'=>'create','title'=>'New contextual objective','responsible_id'=>$carlosEmp,'department_id'=>$project,'assignment_id'=>$projectAssignment]; $verify=function()use($c,$projectAssignment,$project){$row=Database::row('SELECT assignment_id,department_id FROM objectives WHERE company_id=? AND title=?',[$c,'New contextual objective']);context_check($row && (int)$row['assignment_id']===$projectAssignment && (int)$row['department_id']===$project,'Objective POST persists assignment and compatible department');}; require __DIR__.'/../actions/objectives.php'; break;
      case 'delivery_create': $expected=null; $_SESSION['active_assignment_id']=$techAssignment; $_POST+=['action'=>'create','title'=>'New contextual delivery','employee_id'=>$techEmp,'task_id'=>$task]; $verify=function()use($c,$ta){$row=Database::row('SELECT assignment_id FROM deliverables WHERE company_id=? AND title=?',[$c,'New contextual delivery']);context_check($row && (int)$row['assignment_id']===(int)$ta['id'],'Delivery POST inherits task context');}; require __DIR__.'/../actions/deliverables.php'; break;
      case 'contribution_success': $expected=null; $_SESSION['active_assignment_id']=$techAssignment; $another=(int)Database::execute("INSERT INTO evaluation_contributors (company_id,evaluation_id,assignment_id,evaluator_employee_id,objective_score) VALUES (?,?,?,?,12)",[$c,$techEval,$ta['id'],$adminEmp]); $_POST+=['evaluation_id'=>$techEval,'assignment_id'=>$ta['id'],'id'=>$another,'evaluator_employee_id'=>$adminEmp,'objective_score'=>80,'deliverable_score'=>90,'competency_score'=>70,'score'=>100,'comments'=>'Context contribution']; $verify=function()use($c,$techEval,$carlosEmp,$another){$score=Database::value('SELECT score FROM evaluations WHERE id=? AND company_id=?',[$techEval,$c]);$contribution=Database::row('SELECT * FROM evaluation_contributors WHERE evaluation_id=? AND company_id=? AND evaluator_employee_id=?',[$techEval,$c,$carlosEmp]);context_check($score===null && $contribution && (float)$contribution['objective_score']===80.0,'Contribution saves without changing final score');context_check((float)Database::value('SELECT objective_score FROM evaluation_contributors WHERE id=? AND company_id=?',[$another,$c])===12.0,'Contributor cannot overwrite another evaluator');}; require __DIR__.'/../actions/evaluation-contributions.php'; break;
      case 'evaluation_idor': $_POST+=['action'=>'set_score','id'=>$evaluation,'score'=>100]; require __DIR__.'/../actions/evaluations.php'; break;
      case 'task_idor': $_POST+=['action'=>'delete','id'=>$hidden]; require __DIR__.'/../actions/tasks.php'; break;
      case 'review_idor': $_POST+=['action'=>'review','id'=>$del,'decision'=>'aprobar']; require __DIR__.'/../actions/deliverables.php'; break;
      case 'foreign_switch': $_POST+=['assignment_id'=>Database::value('SELECT id FROM employee_assignments WHERE company_id=? AND employee_id=?',[$other,$foreignEmp])]; require __DIR__.'/../actions/switch-assignment.php'; break;
      case 'csrf_switch': $_POST=['assignment_id'=>$techAssignment]; require __DIR__.'/../actions/switch-assignment.php'; break;
      case 'get_switch': $_SERVER['REQUEST_METHOD']='GET'; $expected=405; require __DIR__.'/../actions/switch-assignment.php'; break;
      case 'report_idor': $_SERVER['REQUEST_METHOD']='GET'; require __DIR__.'/../reports.php'; break;
      case 'assignment_escalation': $_POST+=['employee_id'=>$carlosEmp,'id'=>$projectAssignment,'department_id'=>$project,'context_role'=>'department_manager']; require __DIR__.'/../actions/employee-assignments.php'; break;
      case 'contributor_final_score': $_POST+=['evaluation_id'=>$evaluation,'assignment_id'=>$pa['id'],'score'=>100]; require __DIR__.'/../actions/evaluation-contributions.php'; break;
      case 'render': $expected=null; $_SERVER['REQUEST_METHOD']='GET'; $_SESSION['active_assignment_id']=$techAssignment; $_GET=[]; $page=$argv[2] ?? 'dashboard.php'; if(!in_array($page,['dashboard.php','tasks.php','objectives.php','deliverables.php','employees.php','evaluations.php','evaluation-contributions.php','reports.php','departments.php','positions.php','organization.php','employee-assignments.php'],true)) throw new RuntimeException('Invalid page'); if($page==='employee-assignments.php') $_GET['id']=$carlosEmp; set_error_handler(function($s,$m,$f,$l){if(error_reporting() & $s) throw new ErrorException($m,0,$s,$f,$l);}); ob_start(); register_shutdown_function(function() use ($page) { $html=ob_get_clean(); if (strlen($html)<200 || stripos($html,'Fatal error')!==false) {fwrite(STDERR,'FAIL render '.$page.PHP_EOL); exit(1);} echo 'PASS: manager render '.$page.' ('.strlen($html).' bytes)'.PHP_EOL; }); require __DIR__.'/../'.$page; break;
      default: throw new RuntimeException('Unknown case');
    }
    exit;
 }
 context_check(can_manage_department($tech) && !can_manage_department($project),'Carlos manages only Technology in manager context');
 context_check((bool)scoped_resource('tasks',$task,true) && !scoped_resource('tasks',$hidden,true),'Team management respects assignment department');
 context_check((bool)scoped_resource('tasks',$own) && (bool)scoped_resource('objectives',$obj),'Own work remains visible across contexts');
 context_check(!can_evaluate_assignment($pa['id']),'Cannot evaluate Projects employees');
 context_check(!can_evaluate_assignment($techAssignment),'Cannot evaluate self');
 context_check(conversation_mode_with($projectUser)==='free','Shared secondary department permits conversations');
 context_check(conversation_mode_with($foreignUser)==='blocked','Foreign company conversation denied');
 $_SESSION['active_assignment_id']=$projectAssignment;
 context_check(managed_department_id()===0 && !can_manage_employee($techEmp),'Member context removes team authority');
 context_check(scoped_resource('tasks',$own) && !scoped_resource('tasks',$hidden) && !scoped_resource('tasks',$task),'Member sees own tasks only');
 $_SESSION['active_assignment_id']=Database::value('SELECT id FROM employee_assignments WHERE company_id=? AND employee_id=?',[$other,$foreignEmp]);
 context_check((int)active_employee_assignment()['id']===$techAssignment && !isset($_SESSION['active_assignment_id']),'Forged session assignment discarded');
 Database::execute("UPDATE employee_assignments SET status='inactive' WHERE id=? AND company_id=?",[$projectAssignment,$c]);
 $_SESSION['active_assignment_id']=$projectAssignment;
 context_check((int)active_employee_assignment()['id']===$techAssignment,'Revoked context revalidated on request');
 $_SESSION['user_id']=$admin;
 context_check(company_wide_scope() && can_manage_department($project) && scoped_resource('tasks',$hidden,true),'Company admin retains authorized global scope');
 context_check(can('usuarios.gestionar'),'Permission cache follows authenticated user');
 $_POST=['action'=>'create','csrf_token'=>'test-token','assignee_id'=>$projectEmp,'objective_id'=>$obj];
 assignment_action_guard('tasks');
 context_check((int)$_POST['resolved_assignment_id']===$projectAssignment,'Task inherits objective context even with a different assignee');
 $pdo->rollBack(); echo "PASS: all fixtures rolled back\n";
} catch (Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); fwrite(STDERR,'FAIL: '.$e->getMessage().' '.$e->getFile().':'.$e->getLine().PHP_EOL); exit(1); }
