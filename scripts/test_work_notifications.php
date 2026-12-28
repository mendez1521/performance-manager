<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
final class Database {
    public static function value($sql, $params) {
        if (str_contains($sql, 'SELECT u.id FROM employees')) {
            return $params[1] === 7 ? ([10=>100, 20=>200, 30=>300][$params[0]] ?? 0) : 0;
        }
        if (str_contains($sql, 'SELECT supervisor_id')) return 20;
        return 0;
    }
}
function current_company_id() { return 7; }
function current_user() { return ['id'=>100]; }
function employee_assignment($id) { return $id === 55 ? ['employee_id'=>10] : null; }
function primary_employee_assignment($id) { return ['employee_id'=>$id]; }
function job_profile_reviewer($assignment) { return ['user_id'=>200]; }
function create_notification($id,$title,$body,$icon,$target) {
    $GLOBALS['sent'][] = [$id,$title,$body,$target];
    return true;
}
require_once __DIR__ . '/../includes/work_notifications.php';
function check_notice($ok,$label) {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
$GLOBALS['sent'] = [];
foreach (['task','objective','deliverable'] as $kind) {
    check_notice(notify_work_submitted($kind,'Quarterly report',10,55,0,'tasks.php?task=55'), "$kind submission routed");
    $last = end($GLOBALS['sent']);
    check_notice($last[0] === 200 && $last[2] === 'The '.$kind.' "Quarterly report" was submitted. Please review the submission.',
        "$kind English message sent to supervisor");
}
check_notice(notify_work_submitted('deliverable','Report',10,55,30,'deliverables.php?id=1'), 'Designated reviewer routed');
check_notice(end($GLOBALS['sent'])[0] === 300, 'Designated reviewer takes precedence');
check_notice(notify_work_submitted('task','Report',10,55,10,'tasks.php?task=1'), 'Self-review falls back to supervisor');
check_notice(end($GLOBALS['sent'])[0] === 200, 'Supervisor receives fallback');
check_notice(!notify_work_submitted('unknown','Report',10,55,20,'tasks.php'), 'Unknown work type rejected');
