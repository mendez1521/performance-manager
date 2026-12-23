<?php
/** Execute daily from CLI. --dry-run lists due check-ins without writing. */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/../includes/boot.php';
if (!Database::tableExists('performance_checkin_reminders') || !Database::tableExists('performance_plan_agreements')) {
    fwrite(STDERR, "Falta la actualización de recordatorios del ciclo.\n");
    exit(1);
}
$dryRun = in_array('--dry-run', $_SERVER['argv'] ?? [], true);
$today = date('Y-m-d');
$rows = Database::query(
    "SELECT a.company_id,a.id AS assignment_id,a.supervisor_id,p.cycle_id,p.manager_user_id,c.name AS cycle_name,c.starts_on,
            (SELECT MAX(x.held_on) FROM performance_checkins x WHERE x.company_id=a.company_id AND x.cycle_id=p.cycle_id AND x.assignment_id=a.id) AS last_held
     FROM performance_plan_agreements p
     JOIN employee_assignments a ON a.id=p.assignment_id AND a.company_id=p.company_id
     JOIN performance_cycles c ON c.id=p.cycle_id AND c.company_id=p.company_id
     WHERE p.status='acknowledged' AND c.status='activo' AND c.starts_on<=? AND c.ends_on>=?
       AND a.status='active' AND (a.start_date IS NULL OR a.start_date<=?) AND (a.end_date IS NULL OR a.end_date>=?)",
    [$today,$today,$today,$today]
);
$count = 0;
foreach ($rows as $row) {
    $companyId = (int)$row['company_id'];
    $base = $row['last_held'] ?: $row['starts_on'];
    $dueOn = date('Y-m-d', strtotime($base.' +'.performance_checkin_interval_days($companyId).' days'));
    if ($dueOn > $today) continue;
    $manager = (int)$row['manager_user_id'];
    if (!empty($row['supervisor_id'])) {
        $supervisorUser = (int)Database::value('SELECT user_id FROM employees WHERE id=? AND company_id=?', [$row['supervisor_id'],$companyId]);
        if ($supervisorUser) $manager = $supervisorUser;
    }
    if (!$manager || get_setting('notify_'.$companyId.'_'.$manager.'_reminders') === '0') continue;
    if ($dryRun) { echo "Pendiente: empresa $companyId, asignación {$row['assignment_id']}, desde $dueOn\n"; $count++; continue; }
    $insert = Database::getInstance()->getPdo()->prepare('INSERT IGNORE INTO performance_checkin_reminders (company_id,cycle_id,assignment_id,due_on) VALUES (?,?,?,?)');
    $insert->execute([$companyId,$row['cycle_id'],$row['assignment_id'],$dueOn]);
    if ($insert->rowCount() === 1) {
        create_notification($manager,'Seguimiento de desempeño pendiente','Corresponde registrar una conversación del período «'.$row['cycle_name'].'» con un integrante de tu equipo.','clock');
        $count++;
    }
}
echo "Seguimientos pendientes procesados: $count\n";
