<?php
/** Guarda el perfil real de una persona en su asignación activa. */
require_once __DIR__ . '/../includes/boot.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('job-profile.php');
require_csrf();

$employeeId = (int)($_POST['employee_id'] ?? 0);
$assignmentId = (int)($_POST['assignment_id'] ?? 0);
$assignment = job_profile_assignment_for($employeeId, $assignmentId);
require_scope($employeeId > 0 && $assignmentId > 0 && $assignment
    && (int)$assignment['id'] === $assignmentId);

$returnTo = 'job-profile.php?emp=' . $employeeId . '&assignment=' . $assignmentId;
if (!Database::tableExists('employee_job_profiles')) {
    set_flash('error', 'Falta instalar la actualización de perfiles individuales.');
    redirect($returnTo);
}
$existingProfile = Database::row('SELECT id FROM employee_job_profiles WHERE company_id=? AND employee_id=? AND assignment_id=?',
    [current_company_id(), $employeeId, $assignmentId]);
$supervisorAction = $existingProfile && can_supervise_employee_job_profile($assignment);
$action = (string)($_POST['action'] ?? 'save');
if ($action === 'delete') {
    require_scope((bool)$supervisorAction);
    try {
        Database::begin();
        Database::execute('DELETE FROM employee_job_profiles WHERE id=? AND company_id=? AND employee_id=? AND assignment_id=?',
            [(int)$existingProfile['id'], current_company_id(), $employeeId, $assignmentId]);
        audit('employee_job_profile.delete', 'empleado #' . $employeeId . ' asignación #' . $assignmentId);
        Database::commit();
        $recipient = employee_user_id($employeeId);
        if ($recipient && $recipient !== (int)current_user()['id']) {
            try { create_notification($recipient, 'Perfil de puesto eliminado',
                'Tu supervisor eliminó el perfil de este contexto. Puedes completarlo de nuevo con tus funciones actuales.', 'file-text'); }
            catch (Throwable $ignored) { /* La eliminación ya se guardó. */ }
        }
        set_flash('success', 'Perfil eliminado. El empleado puede crearlo de nuevo.');
    } catch (Throwable $error) {
        Database::rollback();
        set_flash('error', 'No se pudo eliminar el perfil individual.');
    }
    redirect($returnTo);
}
require_scope($action === 'save' && (can_edit_employee_job_profile($assignment) || $supervisorAction));

$fields = [
    'general_purpose', 'key_responsibilities', 'key_deliverables',
    'core_competencies', 'leadership_competencies', 'performance_indicators',
];
$data = [];
foreach ($fields as $field) {
    $value = trim((string)($_POST[$field] ?? ''));
    if (mb_strlen($value, 'UTF-8') > 10000) {
        set_flash('error', 'Una sección del perfil supera el límite de texto.');
        redirect($returnTo);
    }
    $data[$field] = $value ?: null;
}
if (!array_filter($data, fn($value) => $value !== null)) {
    set_flash('error', 'Completa al menos una sección con información real del empleado.');
    redirect($returnTo);
}

try {
    Database::begin();
    Database::execute(
        'INSERT INTO employee_job_profiles
         (company_id, employee_id, assignment_id, position_id, general_purpose,
          key_responsibilities, key_deliverables, core_competencies,
          leadership_competencies, performance_indicators, updated_by)
         VALUES (?,?,?,?,?,?,?,?,?,?,?)
         ON DUPLICATE KEY UPDATE
          position_id = VALUES(position_id), general_purpose = VALUES(general_purpose),
          key_responsibilities = VALUES(key_responsibilities), key_deliverables = VALUES(key_deliverables),
          core_competencies = VALUES(core_competencies), leadership_competencies = VALUES(leadership_competencies),
          performance_indicators = VALUES(performance_indicators), updated_by = VALUES(updated_by)',
        array_merge([current_company_id(), $employeeId, $assignmentId, $assignment['position_id'] ?: null],
            array_values($data), [(int)current_user()['id']])
    );
    if (Database::tableExists('employee_job_profile_versions')) {
        $saved = Database::row('SELECT * FROM employee_job_profiles WHERE company_id=? AND employee_id=? AND assignment_id=?', [current_company_id(), $employeeId, $assignmentId]);
        Database::execute('INSERT INTO employee_job_profile_versions (company_id,profile_id,assignment_id,snapshot_json,changed_by) VALUES (?,?,?,?,?)',
            [current_company_id(), $saved['id'], $assignmentId, json_encode($saved, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), (int)current_user()['id']]);
    }
    Database::commit();
    audit('employee_job_profile.save', 'empleado #' . $employeeId . ' asignación #' . $assignmentId);
    set_flash('success', $supervisorAction ? 'El perfil del empleado se actualizó correctamente.' : 'Tu perfil de puesto se guardó correctamente.');
} catch (Throwable $error) {
    Database::rollback();
    set_flash('error', 'No se pudo guardar el perfil individual.');
    redirect($returnTo);
}
try {
    if ($supervisorAction) {
        $recipient = employee_user_id($employeeId);
        if ($recipient && $recipient !== (int)current_user()['id']) create_notification($recipient,
            'Tu perfil de puesto fue actualizado', 'Tu supervisor corrigió tu perfil de puesto. Revísalo en tu contexto de trabajo.', 'file-text');
    } else {
        $supervisorUser = job_profile_reviewer($assignment)['user_id'] ?? null;
        if ($supervisorUser && $supervisorUser !== (int)current_user()['id']) {
            if (!create_notification($supervisorUser, 'Perfil de puesto listo para revisión',
            'Un empleado completó o actualizó su perfil de puesto. Revísalo en su contexto de trabajo.', 'file-text',$returnTo)) set_flash('error','Perfil guardado. No se pudo enviar el aviso.');
        } else {
            set_flash('error','Perfil guardado. No hay un supervisor o jefe de departamento disponible para revisarlo.');
        }
    }
} catch (Throwable $ignored) { /* El perfil ya se guardó. */ }
redirect($returnTo);
