<?php
/** Datos ilustrativos para la empresa de demostración local. Ejecutar solo desde CLI. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/config/database.php';

$companyId = 1;
$company = Database::row('SELECT id, is_demo FROM companies WHERE id=?', [$companyId]);
if (!$company || (int)$company['is_demo'] !== 1) {
    fwrite(STDERR, "La empresa de destino no es de demostración.\n");
    exit(1);
}
$cycle = Database::row("SELECT id FROM performance_cycles WHERE company_id=? AND status='activo' ORDER BY id DESC LIMIT 1", [$companyId]);
$assignment = Database::row("SELECT a.id, a.employee_id, a.department_id, e.supervisor_id FROM employee_assignments a JOIN employees e ON e.id=a.employee_id AND e.company_id=a.company_id WHERE a.company_id=? AND a.id=4 AND a.status='active'", [$companyId]);
if (!$cycle || !$assignment) { fwrite(STDERR, "Falta el ciclo activo o la asignación de ejemplo.\n"); exit(1); }
$cycleId = (int)$cycle['id'];
$assignmentId = (int)$assignment['id'];
$employeeId = (int)$assignment['employee_id'];
$departmentId = (int)$assignment['department_id'];
$managerUserId = (int)Database::value('SELECT user_id FROM employees WHERE id=? AND company_id=?', [$assignment['supervisor_id'], $companyId]);
if (!$managerUserId) { fwrite(STDERR, "Falta el supervisor del empleado de ejemplo.\n"); exit(1); }

function demo_id(string $table, string $where, array $params, string $insert, array $values): int {
    $id = Database::value("SELECT id FROM $table WHERE $where LIMIT 1", $params);
    return $id ? (int)$id : (int)Database::execute($insert, $values);
}

Database::begin();
try {
    $companyGoal = demo_id('performance_goals', 'company_id=? AND cycle_id=? AND title=?',
        [$companyId,$cycleId,'[Ejemplo] Mejorar la calidad del servicio'],
        'INSERT INTO performance_goals (company_id,cycle_id,title,description,success_measure,due_date) VALUES (?,?,?,?,?,?)',
        [$companyId,$cycleId,'[Ejemplo] Mejorar la calidad del servicio','Meta ilustrativa de toda la empresa para conocer la relación entre metas y objetivos.','Alcanzar 90 % de solicitudes resueltas dentro del plazo.','2027-12-15']);
    $departmentGoal = demo_id('performance_goals', 'company_id=? AND cycle_id=? AND title=?',
        [$companyId,$cycleId,'[Ejemplo] Responder solicitudes de Soporte a tiempo'],
        'INSERT INTO performance_goals (company_id,cycle_id,department_id,parent_goal_id,title,description,success_measure,due_date) VALUES (?,?,?,?,?,?,?,?)',
        [$companyId,$cycleId,$departmentId,$companyGoal,'[Ejemplo] Responder solicitudes de Soporte a tiempo','Meta ilustrativa del departamento vinculada a la meta empresarial.','Resolver 9 de cada 10 solicitudes en dos días hábiles.','2027-11-30']);
    $objective = demo_id('objectives', 'company_id=? AND assignment_id=? AND title=?',
        [$companyId,$assignmentId,'[Ejemplo] Organizar el seguimiento semanal de solicitudes'],
        'INSERT INTO objectives (assignment_id,company_id,department_id,responsible_id,title,description,progress,due_date,status,performance_goal_id,success_measure,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW())',
        [$assignmentId,$companyId,$departmentId,$employeeId,'[Ejemplo] Organizar el seguimiento semanal de solicitudes','Objetivo individual ilustrativo vinculado a la meta de Soporte.',35,'2027-09-30','en_curso',$departmentGoal,'Publicar un reporte semanal y mantener 90 % de casos dentro del plazo.']);
    $task = demo_id('tasks', 'company_id=? AND objective_id=? AND title=?',
        [$companyId,$objective,'[Ejemplo] Preparar el primer reporte de solicitudes'],
        'INSERT INTO tasks (assignment_id,company_id,objective_id,assignee_id,created_by,title,description,acceptance_criteria,priority,status,due_date,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW())',
        [$assignmentId,$companyId,$objective,$employeeId,(int)$assignment['supervisor_id'],'[Ejemplo] Preparar el primer reporte de solicitudes','Reunir los casos atendidos y sus tiempos de respuesta.','Reporte con cantidad de casos, tiempos y acciones pendientes.','media','en_progreso','2027-03-15']);
    $agreement = demo_id('performance_plan_agreements', 'company_id=? AND cycle_id=? AND assignment_id=?',
        [$companyId,$cycleId,$assignmentId],
        'INSERT INTO performance_plan_agreements (company_id,cycle_id,assignment_id,employee_id,manager_user_id,reviewer_user_id,plan_summary,success_measures,status,submitted_at) VALUES (?,?,?,?,?,?,?,?,?,NOW())',
        [$companyId,$cycleId,$assignmentId,$employeeId,$managerUserId,null,'[Ejemplo] Carlos organizará el seguimiento de solicitudes del área de Soporte.','Reporte semanal y 90 % de solicitudes resueltas dentro del plazo.','submitted']);
    $behavior = demo_id('performance_behaviors', 'company_id=? AND cycle_id=? AND assignment_id=? AND title=?',
        [$companyId,$cycleId,$assignmentId,'[Ejemplo] Comunicación clara con el equipo'],
        'INSERT INTO performance_behaviors (company_id,cycle_id,assignment_id,employee_id,title,expectation,importance_reason,employee_decision,created_by) VALUES (?,?,?,?,?,?,?,?,?)',
        [$companyId,$cycleId,$assignmentId,$employeeId,'[Ejemplo] Comunicación clara con el equipo','Compartir avances y bloqueos en la reunión semanal.','Permite resolver retrasos antes de afectar las entregas.','pendiente',$managerUserId]);
    $checkin = demo_id('performance_checkins', 'company_id=? AND cycle_id=? AND assignment_id=? AND agreements=?',
        [$companyId,$cycleId,$assignmentId,'[Ejemplo] Revisar el tablero de solicitudes cada viernes.'],
        'INSERT INTO performance_checkins (company_id,cycle_id,assignment_id,employee_id,manager_user_id,held_on,achievements,obstacles,agreements,next_steps,next_date) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
        [$companyId,$cycleId,$assignmentId,$employeeId,$managerUserId,'2027-03-01','[Ejemplo] Se organizó la lista inicial de solicitudes.','Faltan tiempos de respuesta de algunos casos.','[Ejemplo] Revisar el tablero de solicitudes cada viernes.','Completar los datos pendientes y compartir el primer reporte.','2027-04-01']);
    $evaluation = demo_id('evaluations', 'company_id=? AND cycle_id=? AND primary_assignment_id=? AND period=?',
        [$companyId,$cycleId,$assignmentId,'Ejemplo 2027'],
        'INSERT INTO evaluations (primary_assignment_id,company_id,employee_id,type_id,evaluator_id,cycle_id,period,status) VALUES (?,?,?,?,?,?,?,?)',
        [$assignmentId,$companyId,$employeeId,1,(int)$assignment['supervisor_id'],$cycleId,'Ejemplo 2027','en_progreso']);
    if (!Database::value('SELECT evaluation_id FROM evaluation_cycle_reviews WHERE evaluation_id=? AND company_id=?', [$evaluation,$companyId])) {
        Database::execute('INSERT INTO evaluation_cycle_reviews (evaluation_id,company_id,results_summary,behavior_summary,development_actions,manager_notes,updated_by) VALUES (?,?,?,?,?,?,?)',
            [$evaluation,$companyId,'[Ejemplo] El objetivo lleva 35 % de avance y se creó el primer reporte.','[Ejemplo] Se espera comunicación semanal de avances y bloqueos.','[Ejemplo] Reforzar el análisis de tiempos de respuesta.','Registro ilustrativo; aún no representa una calificación final.',$managerUserId]);
    }
    Database::commit();
    echo "Datos de ejemplo listos en empresa $companyId, ciclo $cycleId. Meta empresa $companyGoal, meta departamento $departmentGoal, objetivo $objective, tarea $task, acuerdo $agreement, comportamiento $behavior, seguimiento $checkin, evaluación $evaluation.\n";
} catch (Throwable $e) {
    Database::rollback();
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
