<?php
/**
 * Perfil del empleado - resumen y detalle de todo lo que ha hecho:
 * tareas, objetivos, entregables, evaluaciones, competencias y puntaje.
 */
require_once __DIR__ . '/includes/boot.php';
require_login();
require_once __DIR__ . '/includes/work_progress.php';
require_once __DIR__ . '/includes/report_images.php';
require_scope(can('empleados.ver') || (int)($_GET['id'] ?? 0) === my_employee_id());

$user     = $GLOBALS['current_user'];
$companyId = current_company_id();
$myEmpId  = my_employee_id();
$personal = personal_scope();

$id = (int)($_GET['id'] ?? 0);

// Restricción de alcance: Employee/Manager solo su propio perfil
if ($personal && $id !== $myEmpId) {
    redirect('dashboard.php');
}
if ($id <= 0) {
    redirect('employees.php');
}

$isOwn = ($id === $myEmpId);

// ---- Datos del empleado ----
$emp = Database::row(
    "SELECT e.id, e.status, e.hired_at, e.phone,
            u.name, u.email, u.avatar,
            d.name AS department_name, p.name AS position_name,
            su.name AS supervisor_name
     FROM employees e
     JOIN users u ON u.id = e.user_id
     LEFT JOIN departments d ON d.id = e.department_id
     LEFT JOIN positions p ON p.id = e.position_id
     LEFT JOIN employees se ON se.id = e.supervisor_id
     LEFT JOIN users su ON su.id = se.user_id
     WHERE e.id = $id AND e.company_id = $companyId"
);
if (!$emp) {
    set_flash('error', 'Empleado no encontrado.');
    redirect('employees.php');
}

// ---- Puntaje (metodología de la empresa) ----
$scoringEnabled = (int)(scoring_config($companyId)['enabled'] ?? 1);
$score = $scoringEnabled ? employee_score($companyId, $id, null, null) : null;

// ---- Tareas ----
$tasks = Database::query(
    "SELECT id, title, status, priority, due_date, created_at
     FROM tasks WHERE company_id = ? AND assignee_id = ?
     ORDER BY FIELD(status,'pendiente','en_progreso','en_revision','completada'),
              due_date IS NULL ASC, due_date ASC,
              FIELD(priority,'alta','media','baja'), id DESC",
    [$companyId, $id]
);

// ---- Objetivos (responsable o aportando vía entregables) ----
$objectives = Database::query(
    "SELECT id, title, status, progress, due_date, created_at, responsible_id
     FROM objectives WHERE company_id = ? AND (responsible_id = ? OR id IN (SELECT objective_id FROM deliverables WHERE employee_id = ?))
     ORDER BY FIELD(status,'en_curso','en_riesgo','pendiente','completado'), due_date ASC",
    [$companyId, $id, $id]
);

// ---- Entregables ----
$deliverables = Database::query(
    "SELECT id, title, status, due_date, delivered_at, response_days, feedback
     FROM deliverables WHERE company_id = ? AND employee_id = ? ORDER BY FIELD(status,'pendiente','entregado','rechazado','aprobado','completada'), due_date ASC",
    [$companyId, $id]
);

// ---- Evaluaciones ----
$evaluations = Database::query(
    "SELECT ev.id, ev.status, ev.period, ev.score, ev.auto_score, ev.evaluator_score, et.name AS type_name, eu.name AS evaluator_name
     FROM evaluations ev
     LEFT JOIN evaluation_types et ON et.id = ev.type_id
     LEFT JOIN employees ee ON ee.id = ev.evaluator_id
     LEFT JOIN users eu ON eu.id = ee.user_id
     WHERE ev.company_id = ? AND ev.employee_id = ? ORDER BY ev.period DESC",
    [$companyId, $id]
);

// ---- Competencias (scores registrados) ----
$competencies = Database::query(
    "SELECT c.name, cs.score
     FROM competency_scores cs JOIN competencies c ON c.id = cs.competency_id
     WHERE cs.employee_id = ? ORDER BY cs.score DESC",
    [$id]
);

$assignments = assignment_display_rows($id);

$active_page = $isOwn ? 'my_profile' : 'employees';
$page_title = 'Perfil: ' . $emp['name'];
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <?php if ($f = flash('success')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#dcfce7;color:#16a34a;border-radius:10px;padding:12px;display:block"><?= e($f) ?></div>
      <?php endif; ?>
      <?php if ($err = flash('error')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#fee2e2;color:#dc2626;border-radius:10px;padding:12px;display:block"><?= e($err) ?></div>
      <?php endif; ?>

      <div class="profile-wrap">
        <div class="page-header">
          <div><span class="profile-eyebrow">PERSONAS Y DESEMPEÑO</span><h1><?= $isOwn ? 'Mi perfil' : 'Perfil del colaborador' ?></h1><p class="page-subtitle">Información profesional, responsabilidades y resultados en un solo lugar.</p></div>
        </div>
        <div class="profile-hero card">
          <div class="profile-user">
            <span class="avatar profile-avatar" aria-hidden="true"><?php if ($avatarUrl = report_image_url($emp['avatar'] ?? '', 'avatar')): ?><img src="<?= e($avatarUrl) ?>" alt="" class="profile-avatar-image"><?php else: ?><?= e(initials($emp['name'])) ?><?php endif; ?></span>
            <div>
              <span class="profile-eyebrow">PERFIL PROFESIONAL</span>
              <h2><?= e($emp['name']) ?></h2>
              <p<?= pm_department_attrs($emp['department_name'] ?? null) ?>><?= e($emp['position_name'] ?: 'Sin puesto asignado') ?><?= $emp['department_name'] ? ' · ' . e($emp['department_name']) : '' ?></p>
              <span class="profile-email"><i data-lucide="mail" aria-hidden="true"></i><?= e($emp['email']) ?></span>
            </div>
          </div>
          <div class="profile-meta">
            <div><span class="label">Estado</span><?= badge($emp['status']) ?></div>
            <div><span class="label">Supervisor</span><strong><?= e($emp['supervisor_name'] ?: '—') ?></strong></div>
            <div><span class="label">Ingreso</span><strong><?= $emp['hired_at'] ? fecha($emp['hired_at']) : '—' ?></strong></div>
          </div>
          <div class="profile-actions">
            <?php if ($isOwn): ?><a class="btn btn-primary btn-small" href="#profile-contact"><i data-lucide="pencil" aria-hidden="true"></i> Editar contacto</a><?php endif; ?>
            <a class="btn btn-ghost btn-small" style="width:auto;text-decoration:none" href="reports.php?vista=individual&emp=<?= (int)$id ?>"><i data-lucide="bar-chart-3"></i> Reporte individual</a>
          </div>
        </div>

        <?php if ($isOwn): ?>
          <div class="card profile-photo-card" id="profile-photo">
            <div><h3>Mi foto profesional</h3><p class="text-muted">La foto aparecerá en tu perfil y en tu reporte individual.</p></div>
            <?php if ($imageFeedback = flash('profile_image_feedback')): ?>
              <p class="image-upload-feedback <?= $imageFeedback['type'] === 'success' ? 'is-success' : 'is-error' ?>" role="<?= $imageFeedback['type'] === 'success' ? 'status' : 'alert' ?>"><?= e($imageFeedback['message']) ?></p>
            <?php endif; ?>
            <form method="post" action="actions/report_image.php" enctype="multipart/form-data" class="report-image-form">
              <?= csrf_field() ?><input type="hidden" name="kind" value="avatar">
              <input type="file" name="image" accept="image/jpeg,image/png,image/webp" required aria-label="Elegir foto de perfil">
              <button type="submit" class="btn btn-primary btn-small">Guardar foto</button>
            </form>
            <small class="text-muted">JPG, PNG o WebP · máximo 2 MB</small>
          </div>
        <?php endif; ?>

        <section class="card profile-assignments" aria-labelledby="profile-assignments-title">
          <div class="card-header"><div><h3 id="profile-assignments-title">Mi lugar en la organización</h3><p class="text-muted">Puestos y responsabilidades en cada área.</p></div><a class="link-sm" href="employee-assignments.php?id=<?= $id ?>">Ver asignaciones <span aria-hidden="true">→</span></a></div>
          <div class="profile-assignment-grid">
          <?php foreach ($assignments as $assignment): ?>
            <article class="profile-assignment <?= $assignment['is_primary'] ? 'is-primary' : '' ?>">
              <div class="profile-assignment-heading"><span class="profile-assignment-icon"><i data-lucide="building-2" aria-hidden="true"></i></span><?php if ($assignment['is_primary']): ?><span class="badge badge-primary">Principal</span><?php endif; ?><?= badge($assignment['status']) ?></div>
              <h4<?= pm_department_attrs($assignment['department_name'] ?? null) ?>><?= e($assignment['department_name'] ?: 'Sin departamento') ?></h4>
              <p><?= e($assignment['position_name'] ?: 'Sin puesto') ?></p>
              <div class="profile-assignment-footer"><span><?= $assignment['context_role'] === 'department_manager' ? 'Responsable de departamento' : 'Miembro del equipo' ?></span><strong><?= e($assignment['allocation_percent']) ?>% <small>dedicación</small></strong></div>
            </article>
          <?php endforeach; ?>
          <?php if (!$assignments): ?><p class="text-muted">No hay asignaciones registradas.</p><?php endif; ?>
          </div>
        </section>

        <div class="stats-cards">
          <div class="stat-card">
            <div class="stat-icon blue"><i data-lucide="list-checks"></i></div>
            <div class="stat-info">
              <span class="stat-value"><?= count($tasks) ?></span>
              <span class="stat-label">Tareas</span>
            </div>
            <span class="stat-trend up"><?= count(array_filter($tasks, fn($t) => $t['status'] === 'completada')) ?> completadas</span>
          </div>
          <div class="stat-card">
            <div class="stat-icon green"><i data-lucide="target"></i></div>
            <div class="stat-info">
              <span class="stat-value"><?= count($objectives) ?></span>
              <span class="stat-label">Objetivos</span>
            </div>
            <span class="stat-trend up"><?= count(array_filter($objectives, fn($o) => $o['status'] === 'completado')) ?> completados</span>
          </div>
          <div class="stat-card">
            <div class="stat-icon orange"><i data-lucide="package"></i></div>
            <div class="stat-info">
              <span class="stat-value"><?= count($deliverables) ?></span>
              <span class="stat-label">Entregables</span>
            </div>
            <span class="stat-trend up"><?= count(array_filter($deliverables, fn($d) => in_array($d['status'], ['aprobado','completada'], true))) ?> completados</span>
          </div>
          <div class="stat-card">
            <div class="stat-icon purple"><i data-lucide="bar-chart-3"></i></div>
            <div class="stat-info">
              <span class="stat-value"><?= $score ? number_format($score['total'], 1) : '—' ?></span>
              <span class="stat-label">Puntaje <?= $score ? '/ ' . $score['max_score'] : '' ?></span>
            </div>
            <?php if ($score && $score['max_score'] > 0): ?>
              <span class="stat-trend up"><?= round($score['total'] / $score['max_score'] * 100) ?>% del máximo</span>
            <?php else: ?>
              <span class="stat-trend warn">sin puntaje configurado</span>
            <?php endif; ?>
          </div>
        </div>

        <div class="dashboard-grid">
          <div class="card">
            <div class="card-header">
              <div><h3>Tareas</h3><p class="text-muted">Por estado y fecha límite; sin fecha al final de cada estado.</p></div>
              <a href="tasks.php" class="link-sm">Ver tablero</a>
            </div>
            <?php if (!$tasks): ?>
              <p class="text-muted" style="padding:0 24px 24px">Sin tareas asignadas.</p>
            <?php else: ?>
              <div class="table-responsive"><table class="data-table">
                <thead><tr><th>Tarea</th><th>Prioridad</th><th>Estado</th><th>Límite</th></tr></thead>
                <tbody>
                  <?php foreach ($tasks as $t): ?>
                    <tr>
                      <td><strong data-work-text><?= e($t['title']) ?></strong><?php work_progress_field('task', $t, $id, 'employee_profile.php'); ?></td>
                      <td><span class="badge badge-<?= $t['priority'] === 'alta' ? 'warning' : ($t['priority'] === 'media' ? 'info' : 'secondary') ?>"><?= ucfirst($t['priority']) ?></span></td>
                      <td><?= badge($t['status']) ?></td>
                      <td><?= $t['due_date'] ? fecha($t['due_date']) : '—' ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table></div>
            <?php endif; ?>
          </div>

          <div class="card">
            <div class="card-header">
              <h3>Objetivos</h3>
              <a href="objectives.php" class="link-sm">Ver todos</a>
            </div>
            <?php if (!$objectives): ?>
              <p class="text-muted" style="padding:0 24px 24px">Sin objetivos asignados.</p>
            <?php else: ?>
              <div class="activity-list">
                <?php foreach ($objectives as $o): ?>
                  <div class="activity-item">
                    <span class="avatar avatar-sm" style="background:var(--accent-soft);color:var(--purple)"><?= e(initials($o['title'])) ?></span>
                    <div class="activity-info">
                      <strong data-work-text><?= e($o['title']) ?></strong>
                      <?= badge($o['status']) ?>
                      <?php work_progress_field('objective', $o, $o['responsible_id'], 'employee_profile.php'); ?>
                      <small><?= $o['due_date'] ? fecha($o['due_date']) : 'Sin fecha límite' ?></small>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <div class="dashboard-grid">
          <div class="card">
            <div class="card-header">
              <h3>Entregables</h3>
              <a href="deliverables.php" class="link-sm">Ver todos</a>
            </div>
            <?php if (!$deliverables): ?>
              <p class="text-muted" style="padding:0 24px 24px">Sin entregables asignados.</p>
            <?php else: ?>
              <div class="table-responsive"><table class="data-table">
                <thead><tr><th>Entregable</th><th>Estado</th><th>Entrega</th><th>Retraso</th></tr></thead>
                <tbody>
                  <?php foreach ($deliverables as $d): ?>
                    <tr>
                      <td><strong data-work-text><?= e($d['title']) ?></strong><?php work_progress_field('deliverable', $d, $id, 'employee_profile.php'); ?></td>
                      <td><?= badge($d['status']) ?></td>
                      <td><?= $d['delivered_at'] ? fecha($d['delivered_at']) : '—' ?></td>
                      <td><?= $d['response_days'] !== null ? (float)$d['response_days'] . ' d' : '—' ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table></div>
            <?php endif; ?>
          </div>

          <div class="card">
            <div class="card-header">
              <h3>Evaluaciones</h3>
              <a href="evaluations.php" class="link-sm">Ver todas</a>
            </div>
            <?php if (!$evaluations): ?>
              <p class="text-muted" style="padding:0 24px 24px">Sin evaluaciones registradas.</p>
            <?php else: ?>
              <div class="table-responsive"><table class="data-table">
                <thead><tr><th>Período</th><th>Tipo</th><th>Estado</th><th>Nota final</th><th>Composición</th></tr></thead>
                <tbody>
                  <?php foreach ($evaluations as $ev): ?>
                    <tr>
                      <td><?= e($ev['period']) ?></td>
                      <td><?= e($ev['type_name'] ?: '—') ?></td>
                      <td><?= badge($ev['status']) ?></td>
                      <td><strong><?= $ev['status']==='completada' && $ev['score'] !== null ? (float)$ev['score'] : '—' ?></strong></td>
                      <td>
                        <?php if ($ev['status']==='completada' && $ev['auto_score'] !== null && $ev['evaluator_score'] !== null): ?>
                          <small class="text-muted"><?= (float)$ev['auto_score'] ?> asignaciones + <?= (float)$ev['evaluator_score'] ?> evaluador</small>
                        <?php else: ?>
                          <span class="text-muted">—</span>
                        <?php endif; ?>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table></div>
            <?php endif; ?>
          </div>
        </div>

        <div class="card">
          <div class="card-header">
            <h3>Competencias</h3>
          </div>
          <?php if (!$competencies): ?>
            <p class="text-muted" style="padding:0 24px 24px">Sin puntuaciones de competencias registradas.</p>
          <?php else: ?>
            <div class="comp-bars" style="padding:0 24px 24px">
              <?php foreach ($competencies as $c): ?>
                <div class="comp-bar-item"><span><?= e($c['name']) ?></span><div class="progress-bar"><div class="progress-fill" style="width:<?= min(100,(float)$c['score']) ?>%"></div></div><span><?= (float)$c['score'] ?></span></div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
        <div class="card profile-contact" id="profile-contact">
          <div class="card-header">
            <h3><i data-lucide="phone" style="width:16px;height:16px"></i> Contacto y notificaciones</h3>
          </div>
          <?php if ($isOwn): ?>
            <form action="actions/employee_profile.php" method="post" style="padding:8px 24px 24px">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="update_contact">
              <div class="form-group" style="max-width:360px">
                <label for="empPhone">Número de celular</label>
                <input type="tel" id="empPhone" name="phone" class="form-input" value="<?= e($emp['phone'] ?: '') ?>" placeholder="+1 809 000 0000">
                <small class="text-muted" style="display:block;margin-top:6px">Tu número de contacto. Los avisos se consultan dentro de la plataforma.</small>
              </div>
              <p class="text-muted">Puedes activar los avisos por correo en <a href="notifications.php">Mis preferencias de avisos</a>.</p>
              <div style="margin-top:16px">
                <button class="btn btn-primary btn-small" type="submit"><i data-lucide="save"></i> Guardar</button>
              </div>
            </form>
          <?php else: ?>
            <div style="padding:8px 24px 24px;display:flex;flex-wrap:wrap;gap:24px">
              <div>
                <span class="label">Celular</span>
                <strong><?= e($emp['phone'] ?: 'No registrado') ?></strong>
              </div>
              <div>
                <span class="label">Correo</span>
                <strong><?= e($emp['email'] ?: 'No registrado') ?></strong>
              </div>
            </div>
          <?php endif; ?>
        </div>

      </div>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
