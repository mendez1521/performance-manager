<?php
/** CLI-only read/render regression; run once per page and role level. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/boot.php';
$pages=['dashboard.php','employees.php','employee_profile.php','employee-assignments.php','my-department.php','objectives.php','tasks.php','assigned-work.php','deliverables.php','evaluations.php','evaluation-contributions.php','reports.php','settings.php','organization.php','departments.php','positions.php','job-profiles.php','competencies.php','conversations.php','notifications.php','search.php'];
$page=$argv[1] ?? ''; if (!in_array($page,$pages,true)) exit(2);
$level=(int)($argv[2] ?? 5);
$user=Database::row('SELECT u.* FROM users u JOIN roles r ON r.id=u.role_id WHERE r.level=? AND u.company_id IS NOT NULL AND u.is_active=1 ORDER BY u.id LIMIT 1',[$level]);
if (!$user) { echo "SKIP: no role $level fixture\n"; exit; }
$_SESSION['user_id']=(int)$user['id']; unset($_SESSION['active_assignment_id']); $GLOBALS['current_user']=$user;
$_SERVER['REQUEST_METHOD']='GET'; $_SERVER['SCRIPT_FILENAME']=realpath(__DIR__.'/../'.$page); $_GET=[];
if (in_array($page,['employee_profile.php','employee-assignments.php'],true)) $_GET['id']=my_employee_id();
if ($page==='search.php') $_GET['q']='a';
if ($page==='assigned-work.php' && in_array($argv[3] ?? '', ['tasks','objectives','deliverables'], true)) $_GET['type']=$argv[3];
if ($page==='reports.php' && ($argv[3] ?? '')==='individual-pdf') {
 $_GET=['vista'=>'individual','emp'=>my_employee_id(),'export'=>'pdf'];
}
if ($page==='reports.php' && in_array($argv[3] ?? '', ['department','department-pdf'], true)) {
 $departmentId=Database::value('SELECT id FROM departments WHERE company_id = ? ORDER BY id LIMIT 1',[(int)$user['company_id']]);
 if (!$departmentId) { echo "SKIP: no department fixture\n"; exit; }
 $_GET=['vista'=>'general','modo'=>'departamento','department_id'=>(int)$departmentId];
 if (($argv[3] ?? '')==='department-pdf') $_GET['export']='pdf';
}
set_error_handler(function($severity,$message,$file,$line) { if (!(error_reporting() & $severity)) return false; throw new ErrorException($message,0,$severity,$file,$line); });
$pdfSmoke = $page==='reports.php' && in_array($argv[3] ?? '', ['individual-pdf','department-pdf'], true);
if ($pdfSmoke) register_shutdown_function(function() use ($page,$level) {
 $html=ob_get_contents();
 if (ob_get_level()) ob_end_clean();
 if (strpos($html,'Volver al reporte')===false || strpos($html,'Imprimir o guardar PDF')===false
     || strpos($html,($GLOBALS['argv'][3] ?? '')==='department-pdf' ? 'Reporte de rendimiento' : 'Reporte individual de mejora')===false) {
     fwrite(STDERR,"FAIL: PDF preview missing report content or navigation\n"); exit(1);
 }
 echo "PASS: $page PDF role=$level (".strlen($html)." bytes)\n";
});
ob_start();
try {
 require __DIR__.'/../'.$page;
 $html=ob_get_clean();
 if (strlen($html)<200 || stripos($html,'Fatal error')!==false) throw new RuntimeException('Empty or failed render');
 if ($page==='deliverables.php' && $level===5 && Database::value('SELECT COUNT(*) FROM continuous_deliverables') && (!str_contains($html,'continuous-quick-form') || !str_contains($html,'create_objective') || !str_contains($html,'create_task') || str_contains($html,'Trabajo del equipo'))) throw new RuntimeException('Unified deliverables workspace missing or duplicate menu visible');
 if ($page==='my-department.php' && $level===2 && managed_department_id()>0 && (!str_contains($html,'Mi equipo de proyecto') || !str_contains($html,'Crear tarea') || !str_contains($html,'Crear objetivo'))) throw new RuntimeException('Project leader workspace missing actions');
 echo "PASS: $page role=$level (".strlen($html)." bytes)\n";
} catch (Throwable $e) { ob_end_clean(); fwrite(STDERR,"FAIL: $page role=$level ".$e->getMessage().' '.$e->getFile().':'.$e->getLine().PHP_EOL); exit(1); }
