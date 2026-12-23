<?php
/**
 * Metodología de puntaje por empresa (POST desde settings.php).
 * Guarda pesos por tipo y puntaje máximo en scoring_config.
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();
require_scope(company_wide_scope());
require_permission('configuracion.gestionar', 'settings.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('settings.php');
}

require_csrf();
$companyId = current_company_id();

$maxScore   = max(1, (int)($_POST['max_score'] ?? 100));
$weightT    = max(0, (float)($_POST['weight_tasks'] ?? 0));
$weightO    = max(0, (float)($_POST['weight_objectives'] ?? 0));
$weightD    = max(0, (float)($_POST['weight_deliverables'] ?? 0));
$weightA    = max(0, min(100, (float)($_POST['weight_assignments'] ?? 60)));
$enabled    = !empty($_POST['enabled']) ? 1 : 0;

// Política de puntualidad de la rúbrica de evaluación.
// Por defecto NO se aplica penalización automática: la puntualidad no aplica y
// su peso se reparte entre los demás criterios (no se inventan descuentos).
$punctPolicy = (string)($_POST['punctuality_policy'] ?? 'sin_penalizacion');
if (!in_array($punctPolicy, ['sin_penalizacion', 'binaria', 'proporcional'], true)) {
    $punctPolicy = 'sin_penalizacion';
}
$punctGrace  = max(0, (int)($_POST['punctuality_grace_days'] ?? 0));
$punctStep   = max(0, min(100, (float)($_POST['punctuality_step_points'] ?? 10)));
$punctMin    = max(0, min(100, (float)($_POST['punctuality_min'] ?? 0)));

// Asegura tabla y columna nueva antes de escribir.
scoring_ensure_table();

try {
    Database::execute(
        "INSERT INTO scoring_config (company_id, weight_tasks, weight_objectives, weight_deliverables, weight_assignments, max_score, enabled,
                                     punctuality_policy, punctuality_grace_days, punctuality_step_points, punctuality_min)
         VALUES (?,?,?,?,?,?,?,?,?,?,?)
         ON DUPLICATE KEY UPDATE
           weight_tasks = VALUES(weight_tasks),
           weight_objectives = VALUES(weight_objectives),
           weight_deliverables = VALUES(weight_deliverables),
           weight_assignments = VALUES(weight_assignments),
           max_score = VALUES(max_score),
           enabled = VALUES(enabled),
           punctuality_policy = VALUES(punctuality_policy),
           punctuality_grace_days = VALUES(punctuality_grace_days),
           punctuality_step_points = VALUES(punctuality_step_points),
           punctuality_min = VALUES(punctuality_min)
        ",
        [$companyId, $weightT, $weightO, $weightD, $weightA, $maxScore, $enabled, $punctPolicy, $punctGrace, $punctStep, $punctMin]
    );
    audit('scoring.update', 'pesos T/O/D: ' . $weightT . '/' . $weightO . '/' . $weightD . ' max ' . $maxScore . ' asignaciones ' . $weightA . '% puntualidad: ' . $punctPolicy . ' (tolerancia ' . $punctGrace . 'd, paso ' . $punctStep . ', min ' . $punctMin . ')');
    set_flash('success', 'Metodología de puntaje guardada correctamente.');
} catch (Exception $e) {
    set_flash('error', 'No se pudo guardar la metodología.');
}

redirect('settings.php#metodologia');