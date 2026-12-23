<?php
require_once __DIR__ . '/../includes/boot.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('performance-plan.php'); }
require_csrf(); require_permission('objetivos.crear', 'performance-plan.php');
$companyId = current_company_id();
$action = $_POST['action'] ?? '';
try {
    if (!Database::tableExists('performance_cycles') || !Database::tableExists('performance_goals')) throw new InvalidArgumentException('Primero importa la actualización de la base de datos.');
    if ($action === 'cycle') {
        require_scope(company_wide_scope());
        $name = trim($_POST['name'] ?? ''); $start = $_POST['starts_on'] ?? ''; $end = $_POST['ends_on'] ?? '';
        if ($name === '' || mb_strlen($name)>120 || !DateTime::createFromFormat('!Y-m-d',$start) || !DateTime::createFromFormat('!Y-m-d',$end) || $end < $start) throw new InvalidArgumentException('Revisa el nombre y las fechas del período.');
        Database::execute('INSERT INTO performance_cycles (company_id,name,starts_on,ends_on) VALUES (?,?,?,?)',[$companyId,$name,$start,$end]);
        audit('performance_cycle.create', $name);
    } elseif ($action === 'cycle_status') {
        require_scope(company_wide_scope());
        $cycle = (int)($_POST['cycle_id'] ?? 0);
        $next = (string)($_POST['status'] ?? '');
        $current = Database::row('SELECT id,name,status FROM performance_cycles WHERE id=? AND company_id=?', [$cycle,$companyId]);
        if (!$current || !in_array($next, ['activo','cerrado'], true) ||
            !($current['status']==='borrador' && $next==='activo' || $current['status']==='activo' && $next==='cerrado')) {
            throw new InvalidArgumentException('El cambio de estado del período no es válido.');
        }
        if ($next === 'cerrado' && Database::tableExists('evaluation_cycle_reviews')) {
            $pending = (int)Database::value("SELECT COUNT(*) FROM evaluations WHERE company_id=? AND cycle_id=? AND status<>'completada'", [$companyId,$cycle]);
            if ($pending) throw new InvalidArgumentException('Hay evaluaciones pendientes en este período. Complétalas antes de cerrarlo.');
        }
        if ($next === 'cerrado' && Database::tableExists('performance_plan_agreements')) {
            $openPlans=(int)Database::value("SELECT COUNT(*) FROM performance_plan_agreements WHERE company_id=? AND cycle_id=? AND status<>'acknowledged'",[$companyId,$cycle]);
            if ($openPlans) throw new InvalidArgumentException('Hay planes aún en revisión o pendientes de recepción. Resuélvelos antes de cerrar el período.');
        }
        Database::execute('UPDATE performance_cycles SET status=? WHERE id=? AND company_id=? AND status=?', [$next,$cycle,$companyId,$current['status']]);
        audit('performance_cycle.status', '#'.$cycle.' '.$current['status'].' -> '.$next);
    } elseif ($action === 'goal') {
        $cycle = (int)($_POST['cycle_id'] ?? 0); $dept = (int)($_POST['department_id'] ?? 0); $parent = (int)($_POST['parent_goal_id'] ?? 0);
        $title = trim($_POST['title'] ?? ''); $description=trim($_POST['description'] ?? ''); $measure=trim($_POST['success_measure'] ?? ''); $due=$_POST['due_date'] ?? '';
        if (!$cycle || !Database::value('SELECT id FROM performance_cycles WHERE id=? AND company_id=? AND status<>?',[$cycle,$companyId,'cerrado'])) throw new InvalidArgumentException('El período no está disponible.');
        require_scope($dept ? can_manage_department($dept) : company_wide_scope());
        if ($parent && (!$dept || !Database::value('SELECT id FROM performance_goals WHERE id=? AND company_id=? AND cycle_id=? AND department_id IS NULL',[$parent,$companyId,$cycle]))) throw new InvalidArgumentException('La meta superior debe ser de empresa y del mismo período.');
        if ($title==='' || mb_strlen($title)>150 || mb_strlen($description)>10000 || mb_strlen($measure)>10000) throw new InvalidArgumentException('Revisa el texto de la meta.');
        if ($due && !DateTime::createFromFormat('!Y-m-d',$due)) throw new InvalidArgumentException('La fecha no es válida.');
        Database::execute('INSERT INTO performance_goals (company_id,cycle_id,department_id,parent_goal_id,title,description,success_measure,due_date) VALUES (?,?,?,?,?,?,?,?)',[$companyId,$cycle,$dept?:null,$parent?:null,$title,$description?:null,$measure?:null,$due?:null]);
        audit('performance_goal.create', $title);
    } else throw new InvalidArgumentException('Acción no válida.');
    set_flash('success','Guardado correctamente.');
} catch (Throwable $e) { set_flash('error',$e instanceof InvalidArgumentException ? $e->getMessage() : 'No se pudo guardar el plan.'); }
redirect('performance-plan.php' . (in_array($action,['goal','cycle_status'],true) && !empty($cycle) ? '?cycle='.$cycle : ''));
