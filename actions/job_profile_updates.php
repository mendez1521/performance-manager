<?php
/**
 * Solicitudes de actualización de perfiles de puesto.
 *  - request : el empleado solicita una actualización de su perfil.
 *  - review  : un gestor aprueba o rechaza una solicitud.
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('job-profile.php');
}
require_csrf();

$user      = $GLOBALS['current_user'];
$companyId = current_company_id();
$action    = $_POST['action'] ?? '';

if ($action === 'request') {
    $myEmpId    = my_employee_id();
    $description = trim($_POST['description'] ?? '');
    if (!$myEmpId) {
        set_flash('error', 'No tienes un registro de empleado vinculado.');
        redirect('job-profile.php');
    }
    if (mb_strlen($description, 'UTF-8') < 10) {
        set_flash('error', 'Describe con más detalle la actualización que necesitas (mínimo 10 caracteres).');
        redirect('job-profile.php');
    }
    $assignment = active_employee_assignment();
    if (!$assignment || (int)$assignment['employee_id'] !== $myEmpId) {
        set_flash('error', 'No tienes un registro de empleado vinculado.');
        redirect('job-profile.php');
    }

    $requestId = (int)Database::execute(
        "INSERT INTO job_profile_updates (company_id, employee_id, position_id, description, status)
         VALUES (?,?,?,?, 'pendiente')",
        [$companyId, $myEmpId, $assignment['position_id'] ?: null, $description]
    );

    audit('job_profile.request', 'solicitud #' . $requestId);

    // Notificar al jefe directo (si existe) y al usuario de mayor rango de la empresa.
    $notified = $assignment['supervisor_id'] ? (int)employee_user_id((int)$assignment['supervisor_id']) : 0;
    if ($notified) {
        create_notification($notified, 'Job profile update requested', 'An employee requested an update to their job profile.', 'file-text');
    }
    $top = (int)company_top_user_id();
    if ($top && $top !== $notified) {
        create_notification($top, 'Job profile update requested', 'Review the pending job profile update requests.', 'file-text');
    }

    set_flash('success', 'Solicitud de actualización enviada. Revisa su estado en tu perfil.');
    redirect('job-profile.php');
}

if ($action === 'review') {
    require_scope(company_wide_scope());
    require_permission('puestos.gestionar', 'job-profiles.php');

    $id     = (int)($_POST['id'] ?? 0);
    $status = $_POST['status'] ?? '';
    $note   = trim($_POST['review_note'] ?? '');
    if (!in_array($status, ['aprobado', 'rechazado'], true)) {
        set_flash('error', 'Acción no válida.');
        redirect('job-profiles.php');
    }

    $req = Database::row(
        "SELECT * FROM job_profile_updates WHERE id = ? AND company_id = ?",
        [$id, $companyId]
    );
    if (!$req) {
        set_flash('error', 'Solicitud no encontrada.');
        redirect('job-profiles.php');
    }
    if ($req['status'] !== 'pendiente') {
        set_flash('error', 'Esa solicitud ya fue procesada.');
        redirect('job-profiles.php');
    }

    Database::execute(
        "UPDATE job_profile_updates
         SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ?
         WHERE id = ?",
        [$status, (int)$user['id'], $note ?: null, $id]
    );
    audit('job_profile.review', 'solicitud #' . $id . ' -> ' . $status);

    $empUid = (int)employee_user_id((int)$req['employee_id']);
    if ($empUid) {
        if ($status === 'aprobado') {
            create_notification($empUid, 'Job profile request approved', 'Your job profile update request was approved.', 'check');
        } else {
            create_notification($empUid, 'Job profile request declined', 'Your job profile update request was declined. Contact your direct manager for details.', 'alert-triangle');
        }
    }

    set_flash('success', 'Solicitud ' . ($status === 'aprobado' ? 'aprobada' : 'rechazada') . '.');
    redirect('job-profiles.php');
}

redirect('job-profile.php');
