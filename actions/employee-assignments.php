<?php
require_once __DIR__.'/../includes/boot.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
require_scope(csrf_verify() && company_wide_scope() && can('empleados.editar'));
$employeeId = (int)($_POST['employee_id'] ?? 0);
try {
    save_employee_assignment($employeeId,$_POST,(int)($_POST['id'] ?? 0));
    set_flash('success','Asignación guardada.');
} catch (DomainException $e) {
    if ($e->getCode() === 403) scope_denied();
    set_flash('error',$e->getMessage());
} catch (Throwable $e) { set_flash('error','No se pudo guardar la asignación.'); }
redirect('employee-assignments.php?id='.$employeeId);
