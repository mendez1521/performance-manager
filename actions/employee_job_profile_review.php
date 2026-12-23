<?php
require_once __DIR__ . '/../includes/boot.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('job-profile.php');
require_csrf();

$employeeId = (int)($_POST['employee_id'] ?? 0);
$assignmentId = (int)($_POST['assignment_id'] ?? 0);
$assignment = job_profile_assignment_for($employeeId, $assignmentId);
require_scope($assignment && (int)$assignment['id'] === $assignmentId);
$back = 'job-profile.php?emp=' . $employeeId . '&assignment=' . $assignmentId;
if (!Database::tableExists('employee_job_profile_reviews')) {
    set_flash('error', 'Falta instalar la actualización de revisiones del perfil.');
    redirect($back);
}
$profile = Database::row('SELECT * FROM employee_job_profiles WHERE company_id=? AND employee_id=? AND assignment_id=?', [current_company_id(), $employeeId, $assignmentId]);
if (!$profile) { set_flash('error', 'Primero crea el perfil individual.'); redirect($back); }
$action = (string)($_POST['action'] ?? '');
try {
    if (in_array($action,['approve','reject'],true)) {
        require_scope(job_profile_can_decide($assignment,job_profile_reviewer($assignment)));
        $reject=$action==='reject';
        $reason=is_string($_POST['reason']??null) ? trim($_POST['reason']) : '';
        if (!preg_match('/\S/u',$reason) || mb_strlen($reason)>240)
            throw new InvalidArgumentException(['en'=>'Enter a reason in 240 characters or fewer.', 'fr'=>'Indiquez le motif en 240 caractères maximum.', 'es'=>'Escribe el motivo en un máximo de 240 caracteres.'][app_locale()]);
        Database::begin();
        $profile=Database::row('SELECT * FROM employee_job_profiles WHERE company_id=? AND employee_id=? AND assignment_id=? FOR UPDATE',[current_company_id(),$employeeId,$assignmentId]);
        if (!$profile || !hash_equals(hash('sha256',serialize($profile)),(string)($_POST['version']??'')))
            throw new InvalidArgumentException('El perfil cambió. Vuelve a leerlo antes de decidir.');
        $last = Database::row('SELECT id,reviewed_at,next_review_on,snapshot_json FROM employee_job_profile_reviews WHERE company_id=? AND assignment_id=? ORDER BY id DESC LIMIT 1', [current_company_id(), $assignmentId]);
        if ($last && employee_job_profile_review_matches($profile,$last) && (date('Y-m-d') < $last['next_review_on'] || isset(json_decode($last['snapshot_json'],true)['_rejection']))) {
            throw new InvalidArgumentException('El perfil ya tiene una revisión vigente. Actualízalo o espera la próxima revisión.');
        }
        $profile[$reject ? '_rejection' : '_approval_note']=$reason;
        Database::execute('INSERT INTO employee_job_profile_reviews (company_id,profile_id,assignment_id,reviewed_by,next_review_on,snapshot_json) VALUES (?,?,?,?,?,?)',
            [current_company_id(), $profile['id'], $assignmentId, (int)current_user()['id'], $reject?date('Y-m-d'):date('Y-m-d', strtotime('+1 year')), json_encode($profile, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        $recipient = employee_user_id($employeeId);
        if (!$recipient || (int)$recipient === (int)current_user()['id']) throw new RuntimeException('Invalid recipient');
        $title = $reject ? 'Perfil de puesto rechazado' : 'Perfil de puesto aprobado';
        Database::execute('INSERT INTO notifications (user_id,title,body,icon,target_url) VALUES (?,?,?,?,?)',
            [$recipient,$title,$reason,'file-text',$back]);
        Database::commit();
        audit('employee_job_profile.'.$action, 'asignación #' . $assignmentId);
        set_flash('success',$title);
        try {
            if (get_setting('notify_'.current_company_id().'_'.$recipient.'_email') === '1') {
                $email = Database::value('SELECT email FROM users WHERE id=? AND company_id=?', [$recipient,current_company_id()]);
                if ($email) send_notification_email($email,notification_readable_text($title,pm_user_locale((int)$recipient)),$reason);
            }
        } catch (Throwable $mailError) { error_log('Profile review email could not be sent.'); }
    } elseif ($action === 'acknowledge') {
        require_scope($employeeId === my_employee_id() && can_edit_employee_job_profile($assignment));
        $comment = trim((string)($_POST['employee_comment'] ?? ''));
        if (mb_strlen($comment) > 10000) throw new InvalidArgumentException('El comentario es demasiado largo.');
        $review = Database::row('SELECT id,employee_acknowledged_at,reviewed_by,reviewed_at,next_review_on,snapshot_json FROM employee_job_profile_reviews WHERE company_id=? AND assignment_id=? ORDER BY id DESC LIMIT 1', [current_company_id(), $assignmentId]);
        if (!$review || isset(json_decode($review['snapshot_json'],true)['_rejection']) || $review['employee_acknowledged_at'] || !employee_job_profile_review_matches($profile,$review) || $review['next_review_on'] <= date('Y-m-d')) throw new InvalidArgumentException('No hay una revisión vigente pendiente de recibir.');
        Database::execute('UPDATE employee_job_profile_reviews SET employee_acknowledged_at=NOW(),employee_comment=? WHERE id=? AND company_id=? AND employee_acknowledged_at IS NULL', [$comment ?: null, $review['id'], current_company_id()]);
        if ((int)$review['reviewed_by'] !== (int)current_user()['id']) create_notification((int)$review['reviewed_by'], 'Perfil de puesto recibido', 'El empleado confirmó la lectura de su perfil individual.', 'check');
        audit('employee_job_profile.acknowledge', 'asignación #' . $assignmentId);
        set_flash('success', 'Lectura registrada. Confirmar recepción no significa que estés de acuerdo.');
    } else {
        throw new InvalidArgumentException('Acción no válida.');
    }
} catch (Throwable $error) {
    Database::rollback();
    set_flash('error', $error instanceof InvalidArgumentException ? $error->getMessage() : 'No se pudo registrar la revisión.');
}
redirect($back);
