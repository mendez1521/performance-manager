<?php
/**
 * Runner de recordatorios (CLI / cron).
 *
 * Notifica por correo in-app (tabla notifications):
 *   - Tareas: reminder (vence en N días), overdue (ya vencida).
 *   - Objetivos: obj_overdue (vencido), obj_risk (en riesgo, sin completar).
 *
 * Deduplicación: tabla `task_reminders` guarda (task_id, user_id, kind) para
 * no volver a notificar el mismo recordatorio dos veces. Si la fecha límite
 * se modifica hacia adelante, el runner puede re-notificar al día siguiente.
 *
 * Uso:
 *   php scripts/task_reminders.php [--due-in=0,2] [--no-overdue]
 *   (sin args: vence hoy y en dos días + barrer todas las empresas)
 */
error_reporting(E_ALL);

$isCli = (PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server');
if (!$isCli) {
    http_response_code(403);
    exit('Acceso solo por CLI.');
}

require_once __DIR__ . '/../includes/boot.php';

$args = $_SERVER['argv'] ?? [];
$dueInDays = '0,2';
$doOverdue = true;
foreach ($args as $a) {
    if (strpos($a, '--due-in=') === 0) {
        $dueInDays = substr($a, strlen('--due-in='));
    }
    if ($a === '--no-overdue') $doOverdue = false;
}

$days = array_values(array_filter(array_map('intval', explode(',', $dueInDays)), fn($d) => $d >= 0));
if (!$days) $days = [0, 2];

$today = date('Y-m-d');
$companies = Database::query('SELECT id FROM companies');

function _reminder_user($assigneeId) {
    $assigneeId = (int)$assigneeId;
    if ($assigneeId <= 0) return 0;
    return (int)Database::value('SELECT user_id FROM employees WHERE id = ?', [$assigneeId]);
}

function _reminders_enabled($companyId, $userId) {
    return get_setting('notify_' . (int)$companyId . '_' . (int)$userId . '_reminders') !== '0';
}

function _mark_sent($companyId, $taskId, $userId, $kind) {
    try {
        $res = Database::execute(
            "INSERT IGNORE INTO task_reminders (company_id, task_id, user_id, kind) VALUES (?,?,?,?)",
            [$companyId, $taskId, $userId, $kind]
        );
        // execute() devuelve el id insertado (0 si MySQL ignoró el duplicado).
        return (int)$res > 0;
    } catch (Exception $e) {
        return false;
    }
}

$processed = ['reminder' => 0, 'overdue' => 0, 'obj_overdue' => 0, 'obj_risk' => 0];

foreach ($companies as $comp) {
    $cid = (int)$comp['id'];

    // ---- Recordatorios y vencidos de tareas ----
    foreach ($days as $d) {
        $target = date('Y-m-d', strtotime("+$d day"));
        $tasks = Database::query(
            "SELECT id, title, assignee_id, due_date FROM tasks
             WHERE company_id = ? AND status <> 'completada'
               AND due_date IS NOT NULL AND due_date = ?",
            [$cid, $target]
        );
        foreach ($tasks as $t) {
            $uid = _reminder_user($t['assignee_id']);
            if (!$uid || !_reminders_enabled($cid, $uid)) continue;
            // Incluimos la fecha: un cambio legítimo de vencimiento permite
            // avisar de nuevo sin repetir el mismo aviso en ejecuciones diarias.
            if (!_mark_sent($cid, (int)$t['id'], $uid, 'reminder_' . $d . '_' . date('Ymd', strtotime($target)))) continue;
            create_notification($uid, 'Recordatorio de tarea', '"' . $t['title'] . '" ' . ($d === 0 ? 'vence hoy.' : 'vence el ' . date('d/m/Y', strtotime($target)) . '.'), 'clock');
            $processed['reminder']++;
        }
    }

    if ($doOverdue) {
        $overdue = Database::query(
            "SELECT id, title, assignee_id FROM tasks
             WHERE company_id = ? AND status <> 'completada'
               AND due_date IS NOT NULL AND due_date < ?",
            [$cid, $today]
        );
        foreach ($overdue as $t) {
            $uid = _reminder_user($t['assignee_id']);
            if (!$uid || !_reminders_enabled($cid, $uid)) continue;
            if (!_mark_sent($cid, (int)$t['id'], $uid, 'overdue')) continue;
            create_notification($uid, 'Tarea vencida', '"' . $t['title'] . '" está vencida. Revisa el estado o solicita una reapertura.', 'alert-triangle');
            $processed['overdue']++;
        }
    }

    // ---- Objetivos: vencidos y en riesgo ----
    $objOverdue = Database::query(
        "SELECT id, title, responsible_id FROM objectives
         WHERE company_id = ? AND status <> 'completado'
           AND due_date IS NOT NULL AND due_date < ?",
        [$cid, $today]
    );
    foreach ($objOverdue as $o) {
        $uid = _reminder_user($o['responsible_id']);
        if (!$uid || !_reminders_enabled($cid, $uid)) continue;
        if (!_mark_sent($cid, (int)$o['id'], $uid, 'obj_overdue')) continue;
        create_notification($uid, 'Objetivo vencido', 'El objetivo "' . $o['title'] . '" está vencido. No te desanimes; revisémoslo juntos para retomarlo.', 'alert-triangle');
        $processed['obj_overdue']++;
    }

    $objRisk = Database::query(
        "SELECT id, title, responsible_id FROM objectives
         WHERE company_id = ? AND status = 'en_riesgo' AND progress < 100",
        [$cid]
    );
    foreach ($objRisk as $o) {
        $uid = _reminder_user($o['responsible_id']);
        if (!$uid || !_reminders_enabled($cid, $uid)) continue;
        if (!_mark_sent($cid, (int)$o['id'], $uid, 'obj_risk')) continue;
        create_notification($uid, 'Objetivo en riesgo', 'El objetivo "' . $o['title'] . '" sigue en riesgo. Confiamos en que puedes retomarlo y cumplirlo.', 'alert-triangle');
        $processed['obj_risk']++;
    }
}

if ($isCli) {
    echo 'Recordatorios creados: ' . implode(', ', array_map(fn($k, $v) => "$k=$v", array_keys($processed), $processed)) . "\n";
}

if (Database::tableExists('performance_checkin_reminders')) {
    require __DIR__ . '/performance_checkin_reminders.php';
}
