<?php
require_once __DIR__.'/../includes/boot.php'; require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
require_scope(csrf_verify() && can('evaluaciones.editar'));
$contribution = assignment_transaction(function () {
$c=current_company_id(); $aid=(int)($_POST['assignment_id'] ?? 0); $eid=(int)($_POST['evaluation_id'] ?? 0); $me=my_employee_id();
$a=employee_assignment($aid);
$ev=Database::row('SELECT id,employee_id,evaluator_id,period,status FROM evaluations WHERE id=? AND company_id=? FOR UPDATE',[$eid,$c]);
require_scope($me && $a && $ev && (int)$a['employee_id']===(int)$ev['employee_id'] && can_evaluate_assignment($aid) && $ev['status']!=='completada');
$scores=[];
foreach(['objective_score','deliverable_score','competency_score'] as $key) {
 $value=filter_var($_POST[$key] ?? '',FILTER_VALIDATE_FLOAT);
 require_scope($value!==false && is_finite($value) && $value>=0 && $value<=100); $scores[]=round($value,2);
}
$comments=trim((string)($_POST['comments'] ?? '')); require_scope(mb_strlen($comments)<=5000);
Database::execute("INSERT INTO evaluation_contributors (company_id,evaluation_id,assignment_id,evaluator_employee_id,objective_score,deliverable_score,competency_score,comments,status) VALUES (?,?,?,?,?,?,?,?,'submitted') ON DUPLICATE KEY UPDATE objective_score=VALUES(objective_score),deliverable_score=VALUES(deliverable_score),competency_score=VALUES(competency_score),comments=VALUES(comments),status='submitted'",array_merge([$c,$eid,$aid,$me],$scores,[$comments]));
audit('evaluation.contribution','evaluation #'.$eid.' assignment #'.$aid);
return $ev;
});
try {
    $recipient = employee_user_id((int)$contribution['evaluator_id']);
    if ($recipient && $recipient !== (int)current_user()['id']) {
        create_notification($recipient, 'Evaluation contribution submitted',
            'A contribution was submitted for ' . pm_evaluation_notice_context($contribution,current_company_id()) . '. Open Evaluations to review it.', 'clipboard-list');
    }
} catch (Throwable $error) { error_log('Evaluation contribution notification failed.'); }
set_flash('success','Aportación guardada. La nota final no se ha modificado.'); redirect('evaluation-contributions.php');
