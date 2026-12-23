<?php
require_once __DIR__ . '/includes/boot.php';
require_login();
$viewer = current_user();
$isProvider = (int)$viewer['is_super_admin'] === 1;
require_scope($isProvider || (company_wide_scope() && can('usuarios.ver')));
$companyId = $isProvider ? max(0, (int)($_GET['company_id'] ?? 0)) : current_company_id();
if ($isProvider && $companyId && !Database::value('SELECT id FROM companies WHERE id=?', [$companyId])) $companyId = 0;
$companies = $isProvider ? Database::query('SELECT id,name FROM companies ORDER BY name') : [];
$ready = access_activity_ready();
$where = $companyId ? 's.company_id=?' : '1=1';
$params = $companyId ? [$companyId] : [];
$sessions = $ready ? Database::query(
    "SELECT s.*, u.name AS user_name,u.email,c.name AS company_name,
        TIMESTAMPDIFF(SECOND,s.started_at,COALESCE(s.ended_at,s.last_seen_at)) AS duration_seconds,
        CASE WHEN s.ended_at IS NULL AND s.last_seen_at >= DATE_SUB(NOW(), INTERVAL 5 MINUTE) THEN 1 ELSE 0 END AS online
     FROM user_access_sessions s JOIN users u ON u.id=s.user_id
     LEFT JOIN companies c ON c.id=s.company_id WHERE $where ORDER BY s.started_at DESC LIMIT 150", $params) : [];
$online = 0;
foreach ($sessions as $session) $online += (int)$session['online'];
$active_page = 'access_activity';
$page_title = 'Actividad de acceso';
require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/sidebar.php';
?>
<div class="access-activity-hero"><div class="access-activity-hero-icon" aria-hidden="true"><i data-lucide="activity"></i></div><div><span class="access-activity-eyebrow">ADMINISTRACIÓN · SEGURIDAD</span><h1>Actividad de acceso</h1><p>Consulta las entradas y el tiempo de actividad de las personas en el sistema.</p></div><span class="access-activity-live-label"><i aria-hidden="true"></i> Actualización automática</span></div>
<?php if (!$ready): ?>
<div class="card access-activity-note">Para activar este registro, ejecuta la actualización <code>database/migrations/2026-12-01-user-access-sessions.sql</code> en la base de datos. Las visitas anteriores no se pueden reconstruir.</div>
<?php else: ?>
<div id="access-activity-live">
<div class="access-activity-summary">
  <div class="card access-metric access-metric-online"><div class="access-metric-top"><span>Personas en línea</span><span class="access-metric-icon"><i data-lucide="users-round"></i></span></div><strong data-online-count><?= $online ?></strong><small>Con actividad en los últimos 5 minutos</small></div>
  <div class="card access-metric access-metric-history"><div class="access-metric-top"><span>Ingresos recientes</span><span class="access-metric-icon"><i data-lucide="history"></i></span></div><strong data-session-count><?= count($sessions) ?></strong><small>Hasta 150 sesiones en el historial</small></div>
</div>
<div class="card access-activity-card"><div class="access-activity-card-head"><div><span class="access-activity-eyebrow">SEGUIMIENTO</span><h2>Historial de entradas</h2><p>Entrada, última actividad y duración de cada sesión.</p></div><div class="access-activity-tools"><?php if ($isProvider): ?><div class="access-activity-filter"><label for="activity-company">Empresa</label><select id="activity-company" name="company_id" class="form-input"><option value="0">Todas las empresas</option><?php foreach ($companies as $company): ?><option value="<?= (int)$company['id'] ?>" <?= $companyId===(int)$company['id']?'selected':'' ?>><?= e($company['name']) ?></option><?php endforeach; ?></select></div><?php endif; ?><span class="access-updated" data-access-updated aria-live="polite">Actualizando…</span></div></div>
<div class="table-responsive"><table class="access-activity-table"><thead><tr><th>Persona</th><?php if ($isProvider): ?><th>Empresa</th><?php endif; ?><th>Entrada</th><th>Última actividad</th><th>Salida</th><th>Tiempo observado</th><th>Estado</th></tr></thead><tbody data-access-rows>
<?php foreach ($sessions as $session): $seconds = max(0,(int)$session['duration_seconds']); $time = floor($seconds/3600).' h '.floor(($seconds%3600)/60).' min'; ?>
<tr><td><strong><?= e($session['user_name']) ?></strong><small><?= e($session['email']) ?></small></td><?php if ($isProvider): ?><td><?= e($session['company_name'] ?: 'Plataforma') ?></td><?php endif; ?><td><?= e(fecha($session['started_at'],'d M Y H:i')) ?></td><td><?= e(fecha($session['last_seen_at'],'d M Y H:i')) ?></td><td><?= $session['ended_at'] ? e(fecha($session['ended_at'],'d M Y H:i')) : '—' ?></td><td><?= e($time) ?></td><td><span class="access-state <?= $session['online'] ? 'is-online' : '' ?>"><?= $session['online'] ? 'En línea' : ($session['ended_at'] ? 'Salió' : 'Sin actividad') ?></span></td></tr>
<?php endforeach; ?>
<?php if (!$sessions): ?><tr><td colspan="<?= $isProvider ? 7 : 6 ?>" class="access-empty"><span class="access-empty-icon" aria-hidden="true"><i data-lucide="clock-3"></i></span><strong>Aún no hay accesos registrados</strong><small>Cuando alguien entre, su actividad aparecerá aquí automáticamente.</small></td></tr><?php endif; ?>
</tbody></table></div></div></div>
<?php endif; ?>
<?php require __DIR__ . '/partials/footer.php'; ?>
