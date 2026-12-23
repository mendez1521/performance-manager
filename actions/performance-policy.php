<?php
require_once __DIR__ . '/../includes/boot.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('settings.php#metodologia');
require_csrf();
require_permission('configuracion.gestionar', 'settings.php');
require_scope(company_wide_scope());

$target = filter_input(INPUT_POST, 'behavior_target', FILTER_VALIDATE_INT);
$interval = filter_input(INPUT_POST, 'checkin_days', FILTER_VALIDATE_INT);
if ($target === false || $target === null || $target < 1 || $target > 10 || $interval === false || $interval === null || $interval < 14 || $interval > 180) {
    set_flash('error', 'Elige entre 1 y 10 comportamientos y un seguimiento cada 14 a 180 días.');
    redirect('settings.php#metodologia');
}
set_setting('performance_behavior_target_' . current_company_id(), (string)$target);
set_setting('performance_checkin_days_' . current_company_id(), (string)$interval);
audit('performance.policy', 'comportamientos '.$target.', seguimiento '.$interval.' días');
set_flash('success', 'Reglas del ciclo de desempeño actualizadas.');
redirect('settings.php#metodologia');
