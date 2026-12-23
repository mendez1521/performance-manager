<?php
require_once __DIR__ . '/../includes/boot.php';
require_login();
require_once __DIR__ . '/../includes/work_progress.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
require_csrf();
$returnTo = in_array($_POST['return_to'] ?? '', ['tasks.php','objectives.php','deliverables.php','employee_profile.php','mis-asignaciones.php'], true) ? $_POST['return_to'] : 'mis-asignaciones.php';
if ($returnTo === 'employee_profile.php') $returnTo .= '?id=' . my_employee_id();
$resources = ['task' => ['tasks', 'assignee_id'], 'objective' => ['objectives', 'responsible_id'], 'deliverable' => ['deliverables', 'employee_id']];
$type = (string)($_POST['resource_type'] ?? '');
require_scope(isset($resources[$type]) && my_employee_id() > 0);
[$table, $owner] = $resources[$type];
$id = (int)($_POST['resource_id'] ?? 0);
$companyId = current_company_id();
$employeeId = my_employee_id();
$value = filter_var($_POST['progress'] ?? null, FILTER_VALIDATE_INT);
if ($value === false || $value < 0 || $value > 100) { http_response_code(422); exit('Indica un porcentaje entero entre 0 y 100.'); }
Database::begin();
try {
    $row = Database::row("SELECT id, status FROM $table WHERE id=? AND company_id=? AND $owner=? FOR UPDATE", [$id, $companyId, $employeeId]);
    if (!$row) { Database::rollback(); scope_denied(); }
    if (in_array($row['status'], ['completada','completado','aprobado'], true)) {
        Database::rollback();
        set_flash('error', 'Este trabajo ya está finalizado.');
        redirect($returnTo);
    }
    if (!save_personal_work_progress($type, $id, $value)) throw new RuntimeException('Progress rejected');
    audit('work.progress', $type . ' #' . $id . ' ' . $value . '%');
    Database::commit();
    set_flash('success', 'Avance actualizado. La entrega y aprobación se realizan por separado.');
} catch (Throwable $e) {
    Database::rollback();
    set_flash('error', 'No se pudo guardar el avance. Inténtalo de nuevo.');
}
redirect($returnTo);
