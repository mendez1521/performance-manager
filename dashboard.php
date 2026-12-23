<?php
/**
 * Dashboard - página principal de la aplicación.
 * Conectada a la base de datos real.
 */
require_once __DIR__ . '/includes/boot.php';
require_login();
require_permission('dashboard.ver');

$user = $GLOBALS['current_user'];
$companyId = current_company_id();
$myId = (int)$user['id'];
$personal = personal_scope();
$tier = level_tier();
$subtitleByTier = [
    'colaborador' => 'Resumen de tu trabajo y pendientes',
    'lider'       => 'Tu trabajo y el de tu equipo',
    'gestor'      => 'Resumen del rendimiento de tu área',
    'ejecutivo'   => 'Visión ejecutiva de la empresa',
    'super'       => 'Visión ejecutiva de la empresa',
];
$subtitle = $subtitleByTier[$tier] ?? 'Resumen de tu trabajo';

// En el esquema Colaborador, el home apunta a Mis Asignaciones en vez de los tableros.
$workboard = $tier === 'colaborador' ? 'mis-asignaciones.php' : 'deliverables.php';
$taskboard = $tier === 'colaborador' ? 'mis-asignaciones.php' : 'tasks.php';

// Los períodos son etiquetas de negocio; no se infieren fechas de valores ambiguos.
$dashboardEvalScope=resource_scope_sql('evaluations','ev');
$dashboardDeliveryScope=resource_scope_sql('deliverables','del');
$dashboardPeriodScope=resource_scope_sql('evaluations','evaluations');
$periodOptions = Database::query("SELECT DISTINCT period FROM evaluations WHERE company_id = ? AND $dashboardPeriodScope AND period IS NOT NULL AND period <> '' ORDER BY period DESC", [$companyId]);
$period = is_string($_GET['period'] ?? null) ? $_GET['period'] : '';
if (!in_array($period, array_column($periodOptions, 'period'), true)) $period = '';
$periodLabel = $period === '' ? 'Todos los períodos' : $period;
$evaluationFilter = $period === '' ? '' : ' AND period = ?';
$evaluationParams = $period === '' ? [$companyId] : [$companyId, $period];

// ---- Datos para el dashboard ----
if ($personal) {
    $myEmp = my_employee_id();
    $stats = [
        'tasks'   => (int)Database::value("SELECT COUNT(*) FROM tasks WHERE company_id = ? AND assignee_id = ?", [$companyId, $myEmp]),
        'pending' => (int)Database::value("SELECT COUNT(*) FROM tasks WHERE company_id = ? AND assignee_id = ? AND status='pendiente'", [$companyId, $myEmp]),
        'deliveries' => (int)Database::value("SELECT COUNT(*) FROM deliverables WHERE company_id = ? AND employee_id = ? AND status IN ('pendiente','entregado','rechazado')", [$companyId, $myEmp]),
        'pendentregas' => (int)Database::value("SELECT COUNT(*) FROM deliverables WHERE company_id = ? AND employee_id = ? AND status IN ('pendiente','rechazado')", [$companyId, $myEmp]),
        'score'   => (float)(Database::value("SELECT ROUND(AVG(score),1) FROM evaluations WHERE company_id = ? AND employee_id = ? AND status='completada' AND score IS NOT NULL", [$companyId, $myEmp]) ?: 0),
    ];
    $avgScore = $stats['score'];
    $objPct = 0;
    $companyName = 'Mi espacio';

    $deliv = Database::query(
        "SELECT id, title, status, due_date, delivered_at
         FROM deliverables
         WHERE company_id = ? AND employee_id = ? AND status IN ('pendiente','entregado','rechazado')
         ORDER BY FIELD(status,'pendiente','rechazado','entregado'), due_date ASC LIMIT 8",
        [$companyId, $myEmp]
    );
    $myTasks = Database::query(
        "SELECT id, title, status, due_date
         FROM tasks
         WHERE company_id = ? AND assignee_id = ? AND status <> 'completada'
         ORDER BY FIELD(status,'pendiente','en_progreso','en_revision'),
                  due_date IS NULL ASC, due_date ASC,
                  FIELD(priority,'alta','media','baja'), id DESC LIMIT 8",
        [$companyId, $myEmp]
    );
} else {
    $stats = [
        'employees'  => (int)Database::value("SELECT COUNT(*) FROM employees WHERE company_id = ? AND status = 'active'", [$companyId]),
        'objectives' => (int)Database::value("SELECT COUNT(*) FROM objectives WHERE company_id = ?", [$companyId]),
        'tasks'      => (int)Database::value("SELECT COUNT(*) FROM tasks WHERE company_id = ? AND status <> 'completada'", [$companyId]),
        'pending'    => (int)Database::value("SELECT COUNT(*) FROM tasks WHERE company_id = ? AND status='pendiente'", [$companyId]),
    ];
    $objCompleted = (int)Database::value("SELECT COUNT(*) FROM objectives WHERE company_id = ? AND progress >= 100", [$companyId]);
    $objTotal = $stats['objectives'];
    $objPct = $objTotal > 0 ? round($objCompleted / $objTotal * 100) : 0;

    $avgScore = Database::value("SELECT ROUND(AVG(score),1) FROM evaluations WHERE company_id = ? AND status='completada' AND score IS NOT NULL", [$companyId]);
    $avgScore = $avgScore ?: 0;
}

// ---- Datos extra por esquema (líder de equipo / ejecutivo) ----
$leaderStats = null;
if (managed_department_id() && $myEmp = my_employee_id()) {
    $myDept = managed_department_id();
    $leaderTaskScope = resource_scope_sql('tasks','tasks',false);
    $leaderStats = [
        'deptName' => $myDept > 0 ? (string)Database::value('SELECT name FROM departments WHERE id = ?', [$myDept]) : null,
        'team'     => $myDept > 0 ? (int)Database::value("SELECT COUNT(DISTINCT employee_id) FROM employee_assignments WHERE company_id = ? AND department_id = ? AND employee_id <> ? AND status = 'active' AND (start_date IS NULL OR start_date <= CURDATE()) AND (end_date IS NULL OR end_date >= CURDATE())", [$companyId, $myDept, $myEmp]) : 0,
        'created'  => (int)Database::value("SELECT COUNT(*) FROM tasks WHERE $leaderTaskScope"),
        'pending'  => (int)Database::value("SELECT COUNT(*) FROM tasks WHERE $leaderTaskScope AND status = 'pendiente'"),
    ];
}

$execStats = null;
if ($tier === 'ejecutivo' || $tier === 'super') {
    $execStats = [
        'depts'   => (int)Database::value("SELECT COUNT(*) FROM departments WHERE company_id = ?", [$companyId]),
        'puestos' => (int)Database::value("SELECT COUNT(*) FROM positions WHERE company_id = ?", [$companyId]),
        'access' => (string)Database::value('SELECT status FROM companies WHERE id = ?', [$companyId]),
    ];
}

// ---- Nombre de la empresa activa ----
$companyName = (string)Database::value("SELECT name FROM companies WHERE id = ?", [$companyId]);
if ($companyName === '') {
    $companyName = '—';
}

// ---- Próximas evaluaciones ----
$upcoming = Database::query(
    "SELECT ev.id, ev.status, ev.period, et.name AS type_name,
            u.name AS employee_name, u.avatar AS employee_avatar
     FROM evaluations ev
     JOIN employees emp ON emp.id = ev.employee_id AND emp.company_id = ev.company_id
     JOIN users u ON u.id = emp.user_id
     LEFT JOIN evaluation_types et ON et.id = ev.type_id
     WHERE ev.company_id = ? AND $dashboardEvalScope AND ev.status IN ('pendiente','programada') AND (? = '' OR ev.period = ?)
     ORDER BY FIELD(ev.status,'pendiente','programada')
     LIMIT 5",
    [$companyId, $period, $period]
);

// ---- Top rendimiento (por evaluaciones o por metodología) ----
$top = Database::query(
    "SELECT emp.id AS employee_id, u.name AS employee_name, u.avatar AS employee_avatar, d.name AS department_name, ROUND(AVG(ev.score),1) AS score
     FROM evaluations ev
     JOIN employees emp ON emp.id = ev.employee_id AND emp.company_id = ev.company_id
     JOIN users u ON u.id = emp.user_id
     LEFT JOIN departments d ON d.id = emp.department_id
     WHERE ev.company_id = ? AND $dashboardEvalScope AND ev.status = 'completada' AND ev.score IS NOT NULL AND (? = '' OR ev.period = ?)
     GROUP BY emp.id, u.name, u.avatar, d.name
     ORDER BY score DESC, emp.id
     LIMIT 5",
    [$companyId, $period, $period]
);

// El promedio y el gráfico usan únicamente evaluaciones completadas del período.
$scoreParams = $evaluationParams;
$scoreFilter = $evaluationFilter;
if ($personal) { $scoreFilter .= ' AND employee_id = ?'; $scoreParams[] = my_employee_id(); }
$avgScore = Database::value("SELECT ROUND(AVG(score),1) FROM evaluations WHERE company_id = ? AND status = 'completada' AND score IS NOT NULL" . $scoreFilter, $scoreParams);
if ($personal) $stats['score'] = $avgScore;
$scoreByPeriod = Database::query("SELECT period, ROUND(AVG(score),1) AS score FROM evaluations WHERE company_id = ? AND status = 'completada' AND score IS NOT NULL" . $scoreFilter . " GROUP BY period ORDER BY period", $scoreParams);
$taskChartParams = [$companyId];
$taskChartFilter = '';
if ($personal) { $taskChartFilter = ' AND assignee_id = ?'; $taskChartParams[] = my_employee_id(); }
$taskStatusRows = Database::query("SELECT status, COUNT(*) AS total FROM tasks WHERE company_id = ?$taskChartFilter GROUP BY status", $taskChartParams);
$taskChartCounts = ['pendiente' => 0, 'en_progreso' => 0, 'en_revision' => 0, 'completada' => 0];
foreach ($taskStatusRows as $row) if (isset($taskChartCounts[$row['status']])) $taskChartCounts[$row['status']] = (int)$row['total'];
$taskChartTotal = array_sum($taskChartCounts);

// ---- Actividad reciente (entregables + tareas recientes) ----
$recentActivity = [];
$recentDeliveries = Database::query(
    "SELECT u.name AS who, u.avatar AS who_avatar, 'entregó' AS action, del.title AS what, del.delivered_at AS created_at
     FROM deliverables del JOIN employees emp ON emp.id = del.employee_id AND emp.company_id = del.company_id
     JOIN users u ON u.id = emp.user_id
     WHERE del.company_id = ? AND $dashboardDeliveryScope AND del.delivered_at IS NOT NULL ORDER BY del.delivered_at DESC LIMIT 4",
    [$companyId]
);
$notifs = Database::query("SELECT title AS what, body AS who, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 4", [$myId]);

// Use the same notification formatter for both dashboard layouts and the bell.
$renderActivityNotice = static function (array $notice): void {
    $copy = [];
    foreach (['es','en','fr'] as $lang) {
        foreach (['what','who'] as $field) {
            $copy[$field][$lang] = e(notification_readable_text((string)$notice[$field], $lang));
        }
    }
    ?>
    <div class="activity-info">
      <strong data-locale-text-es="<?= $copy['what']['es'] ?>" data-locale-text-en="<?= $copy['what']['en'] ?>" data-locale-text-fr="<?= $copy['what']['fr'] ?>"><?= $copy['what'][app_locale()] ?></strong>
      <span data-locale-text-es="<?= $copy['who']['es'] ?>" data-locale-text-en="<?= $copy['who']['en'] ?>" data-locale-text-fr="<?= $copy['who']['fr'] ?>"><?= $copy['who'][app_locale()] ?></span>
      <small data-localized-short-date="<?= e($notice['created_at']) ?>"><?= e(localized_short_date($notice['created_at'])) ?></small>
    </div>
    <?php
};

$active_page = 'dashboard';
$page_title = 'Dashboard';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="page-header">
        <div>
<h1>Dashboard</h1>
          <p class="page-subtitle"><?= e($subtitle) ?></p>
        </div>
        <div class="page-actions">
          <form data-live-filter method="get" action="dashboard.php" style="margin:0">
            <select class="form-select" name="period">
              <option value="">Todos los períodos</option>
              <?php foreach ($periodOptions as $option): ?>
                <option value="<?= e($option['period']) ?>" <?= $period === (string)$option['period'] ? 'selected' : '' ?>><?= e($option['period']) ?></option>
              <?php endforeach; ?>
            </select>
          </form>
        </div>
      </div>

      <?php if ($f = flash('success')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#dcfce7;color:#16a34a;border-radius:10px;padding:12px;display:block"><?= e($f) ?></div>
      <?php endif; ?>

      <?php if ($personal): ?>

      <div class="stats-cards">
        <div class="stat-card" data-guide="tasks">
          <div class="stat-icon blue"><i data-lucide="list-checks"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $stats['tasks'] ?></span>
            <span class="stat-label">Mis tareas activas</span>
          </div>
          <span class="stat-trend warn"><?= $stats['pending'] ?> pendientes</span>
        </div>
        <div class="stat-card" data-guide="upload">
          <div class="stat-icon orange"><i data-lucide="package"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $stats['pendentregas'] ?></span>
            <span class="stat-label">Entregas por subir</span>
          </div>
          <span class="stat-trend up">sube tu documento a tiempo</span>
        </div>
        <div class="stat-card" data-guide="review">
          <div class="stat-icon green"><i data-lucide="target"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $stats['deliveries'] ?></span>
            <span class="stat-label">Mis entregas en seguimiento</span>
          </div>
          <span class="stat-trend up">revisa el estado de cada una</span>
        </div>
        <div class="stat-card" data-guide="score">
          <div class="stat-icon purple"><i data-lucide="bar-chart-3"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $stats['score'] === null ? 'Sin datos' : number_format($stats['score'], 1) ?></span>
            <span class="stat-label">Mi rendimiento promedio</span>
          </div>
          <span class="stat-trend up">según evaluaciones</span>
        </div>
      </div>

      <?php if ($leaderStats): ?>
      <section class="card dashboard-team-hub" aria-label="Gestión del equipo">
        <div><span class="profile-eyebrow">GESTIÓN DEL EQUIPO</span><h2><?= e($leaderStats['deptName'] ?: 'Mi equipo') ?></h2><p><?= $leaderStats['team'] ?> integrante<?= $leaderStats['team'] === 1 ? '' : 's' ?> adicional<?= $leaderStats['team'] === 1 ? '' : 'es' ?> · <?= $leaderStats['pending'] ?> tarea<?= $leaderStats['pending'] === 1 ? '' : 's' ?> pendiente<?= $leaderStats['pending'] === 1 ? '' : 's' ?></p></div>
        <div class="dashboard-team-actions"><a class="btn btn-outline btn-small" href="my-department.php">Ver equipo</a><?php if (can('tareas.crear')): ?><a class="btn btn-primary btn-small" href="tasks.php">Asignar tarea</a><?php endif; ?><?php if (can('objetivos.crear')): ?><a class="btn btn-outline btn-small" href="objectives.php">Crear objetivo</a><?php endif; ?></div>
      </section>
      <?php endif; ?>

      <?php require __DIR__ . '/partials/dashboard-charts.php'; ?>

      <div class="dashboard-grid">
        <div class="card" data-guide="mine">
          <div class="card-header">
            <h3>Mis entregables</h3>
            <a href="<?= e($workboard) ?>" class="link-sm">Ver todos</a>
          </div>
          <div class="activity-list">
            <?php if (!$deliv): ?>
              <div class="activity-item"><div class="activity-info"><small class="text-muted">Todavía no tienes entregables asignados.</small></div></div>
            <?php endif; ?>
            <?php foreach ($deliv as $d): ?>
              <div class="activity-item">
                <span class="avatar avatar-sm" style="background:var(--accent-soft);color:#3730a3"><?= e(initials($d['title'])) ?></span>
                <div class="activity-info">
                  <strong data-work-text><?= e($d['title']) ?></strong>
                  <?= badge($d['status']) ?>
                  <small><?= $d['due_date'] ? 'Límite: ' . fecha($d['due_date']) : '' ?></small>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="card" data-guide="pending">
          <div class="card-header">
            <h3>Mis tareas pendientes</h3>
            <a href="<?= e($taskboard) ?>" class="link-sm">Ver tablero</a>
          </div>
          <div class="activity-list">
            <?php if (!$myTasks): ?>
              <div class="activity-item"><div class="activity-info"><small class="text-muted">No tienes tareas pendientes.</small></div></div>
            <?php endif; ?>
            <?php foreach ($myTasks as $t): ?>
              <div class="activity-item">
                <span class="avatar avatar-sm" style="background:#dcfce7;color:#166534"><?= e(initials($t['title'])) ?></span>
                <div class="activity-info">
                  <strong data-work-text><?= e($t['title']) ?></strong>
                  <?= badge($t['status']) ?>
                  <small><?= $t['due_date'] ? 'Límite: ' . fecha($t['due_date']) : '' ?></small>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <div class="card" data-guide="activity">
        <div class="card-header">
          <h3>Actividad reciente</h3>
        </div>
        <div class="activity-list">
          <?php if (!$notifs): ?>
            <div class="activity-item"><div class="activity-info"><small class="text-muted">Sin actividad reciente todavía.</small></div></div>
          <?php endif; ?>
          <?php foreach ($notifs as $n): ?>
            <div class="activity-item">
              <span class="avatar avatar-sm" style="background:var(--primary-soft);color:var(--primary-dark)"><i data-lucide="bell" style="width:14px;height:14px"></i></span>
              <?php $renderActivityNotice($n); ?>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <?php else: ?>

      <div class="stats-cards">
        <div class="stat-card" data-guide="staff">
          <div class="stat-icon blue"><i data-lucide="users"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $stats['employees'] ?></span>
            <span class="stat-label">Empleados activos</span>
          </div>
          <span class="stat-trend up">Empresa: <?= e($companyName) ?></span>
        </div>
        <div class="stat-card" data-guide="goals">
          <div class="stat-icon green"><i data-lucide="target"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $stats['objectives'] ?></span>
            <span class="stat-label">Objetivos totales</span>
          </div>
          <span class="stat-trend up"><?= $objPct ?>% completados</span>
        </div>
        <div class="stat-card" data-guide="tasks">
          <div class="stat-icon purple"><i data-lucide="list-checks"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $stats['tasks'] ?></span>
            <span class="stat-label">Tareas activas</span>
          </div>
          <span class="stat-trend warn"><?= $stats['pending'] ?> pendientes</span>
        </div>
        <div class="stat-card" data-guide="score">
          <div class="stat-icon orange"><i data-lucide="bar-chart-3"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $avgScore === null ? 'Sin datos' : number_format($avgScore, 1) ?></span>
            <span class="stat-label">Rendimiento promedio</span>
          </div>
          <span class="stat-trend up">según evaluaciones</span>
        </div>
      </div>

      <?php require __DIR__ . '/partials/dashboard-charts.php'; ?>

      <div class="card dashboard-activity-card">
          <div class="card-header">
            <h3>Actividad reciente</h3>
            <a href="conversations.php" class="link-sm">Ver todo</a>
          </div>
          <div class="activity-list">
            <?php if (!$recentDeliveries && !$notifs): ?>
              <div class="activity-item"><div class="activity-info"><small>Sin actividad reciente todavía.</small></div></div>
            <?php endif; ?>
            <?php foreach ($recentDeliveries as $a): ?>
              <div class="activity-item">
                <?= person_avatar_html($a['who'], $a['who_avatar'] ?? '', 'avatar avatar-sm') ?>
                <div class="activity-info"><strong><?= e($a['who']) ?></strong> <span data-locale-text-es="entregó" data-locale-text-en="submitted" data-locale-text-fr="a remis"><?= app_locale() === 'fr' ? 'a remis' : (app_locale() === 'en' ? 'submitted' : 'entregó') ?></span> "<span data-work-text><?= e($a['what']) ?></span>"<small>Entregable</small></div>
              </div>
            <?php endforeach; ?>
            <?php foreach ($notifs as $n): ?>
              <div class="activity-item">
                <span class="avatar avatar-sm" style="background:var(--primary-soft);color:var(--primary-dark)"><i data-lucide="bell" style="width:14px;height:14px"></i></span>
                <?php $renderActivityNotice($n); ?>
              </div>
            <?php endforeach; ?>
          </div>
      </div>

      <div class="dashboard-grid">
        <div class="card" data-guide="upcoming">
          <div class="card-header">
            <h3>Próximas evaluaciones</h3>
            <a href="evaluations.php" class="link-sm">Ver todas</a>
          </div>
          <table class="data-table">
            <thead>
              <tr><th>Empleado</th><th>Tipo</th><th>Período</th><th>Estado</th></tr>
            </thead>
            <tbody>
              <?php if (!$upcoming): ?>
                <tr><td colspan="4" class="text-muted">No hay evaluaciones pendientes.</td></tr>
              <?php endif; ?>
              <?php foreach ($upcoming as $ev): ?>
                <tr>
                  <td><div class="cell-user"><?= person_avatar_html($ev['employee_name'], $ev['employee_avatar'] ?? '', 'avatar avatar-sm') ?> <?= e($ev['employee_name']) ?></div></td>
                  <td><?= e($ev['type_name'] ?: '—') ?></td>
                  <td><?= e($ev['period']) ?></td>
                  <td><?= badge($ev['status']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div class="card" data-guide="ranking">
          <div class="card-header">
            <h3>Top rendimiento</h3>
            <a href="reports.php" class="link-sm">Ver reporte</a>
          </div>
          <div class="ranking-list">
<?php foreach ($top as $i => $t): ?>
              <a class="ranking-item" href="employee_profile.php?id=<?= (int)$t['employee_id'] ?>" style="text-decoration:none;color:inherit">
                <span class="ranking-pos"><?= $i + 1 ?></span>
                <?= person_avatar_html($t['employee_name'], $t['employee_avatar'] ?? '', 'avatar avatar-sm') ?>
                <div class="ranking-info"><strong><?= e($t['employee_name']) ?></strong><small<?= pm_department_attrs($t['department_name'] ?? null) ?>><?= e($t['department_name'] ?: '—') ?></small></div>
                <span class="ranking-score"><?= (float)$t['score'] ?></span>
              </a>
<?php endforeach; ?>
          </div>
        </div>
</div>

      <?php if ($execStats): ?>
      <div class="stats-cards" style="margin-top:20px">
        <div class="stat-card" data-guide="areas">
          <div class="stat-icon blue"><i data-lucide="boxes"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $execStats['depts'] ?></span>
            <span class="stat-label">Departamentos</span>
          </div>
          <span class="stat-trend up">estructura organizacional</span>
        </div>
        <div class="stat-card" data-guide="roles">
          <div class="stat-icon green"><i data-lucide="briefcase"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= $execStats['puestos'] ?></span>
            <span class="stat-label">Puestos definidos</span>
          </div>
          <span class="stat-trend up">catálogo de la empresa</span>
        </div>
        <div class="stat-card" data-guide="access">
          <div class="stat-icon purple"><i data-lucide="credit-card"></i></div>
          <div class="stat-info">
            <span class="stat-value"><?= badge($execStats['access']) ?></span>
            <span class="stat-label">Estado del acceso</span>
          </div>
          <span class="stat-trend up">Acuerdo telefónico</span>
        </div>
      </div>
      <?php endif; ?>
      <?php endif; ?>
<?php require_once __DIR__ . '/partials/footer.php'; ?>

