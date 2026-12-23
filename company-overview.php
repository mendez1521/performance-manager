<?php
/** Panorama de una empresa para el administrador de la plataforma. */
require_once __DIR__ . '/includes/boot.php';
require_super_admin();

$companyId = (int)($_GET['id'] ?? 0);
$company = $companyId > 0
    ? Database::row('SELECT id, name, email, phone, address, sector, country, status, is_demo, created_at FROM companies WHERE id = ?', [$companyId])
    : null;
if (!$company) {
    http_response_code(404);
    exit('Empresa no encontrada.');
}

$count = function ($table, $extra = '') use ($companyId) {
    return (int)Database::value("SELECT COUNT(*) FROM $table WHERE company_id = ? $extra", [$companyId]);
};
$totals = [
    'Empleados' => $count('employees'),
    'Departamentos' => $count('departments'),
    'Tareas' => $count('tasks'),
    'Objetivos' => $count('objectives'),
    'Entregables' => $count('deliverables'),
    'Evaluaciones' => $count('evaluations'),
];
$progress = [
    'Tareas' => [
        'Pendientes' => $count('tasks', "AND status = 'pendiente'"),
        'En progreso' => $count('tasks', "AND status = 'en_progreso'"),
        'En revisión' => $count('tasks', "AND status = 'en_revision'"),
        'Completadas' => $count('tasks', "AND status = 'completada'"),
    ],
    'Objetivos' => [
        'Pendientes' => $count('objectives', "AND status = 'pendiente'"),
        'En curso' => $count('objectives', "AND status = 'en_curso'"),
        'En riesgo' => $count('objectives', "AND status = 'en_riesgo'"),
        'Completados' => $count('objectives', "AND status = 'completado'"),
    ],
    'Entregables' => [
        'Pendientes' => $count('deliverables', "AND status = 'pendiente'"),
        'Por revisar' => $count('deliverables', "AND status = 'entregado'"),
        'Devueltos' => $count('deliverables', "AND status = 'rechazado'"),
        'Aprobados' => $count('deliverables', "AND status IN ('aprobado','completada')"),
    ],
];
$admin = Database::row(
    'SELECT u.name, u.email FROM users u LEFT JOIN roles r ON r.id = u.role_id
     WHERE u.company_id = ? ORDER BY COALESCE(r.level,0) DESC, u.id ASC LIMIT 1',
    [$companyId]
);
$departments = Database::query(
    'SELECT d.name, COUNT(e.id) AS people FROM departments d
     LEFT JOIN employees e ON e.department_id = d.id AND e.company_id = d.company_id
     WHERE d.company_id = ? GROUP BY d.id, d.name ORDER BY people DESC, d.name LIMIT 6',
    [$companyId]
);
$recent = [
    'Tareas' => Database::query(
        'SELECT t.title, t.status, t.created_at, u.name AS owner_name FROM tasks t
         LEFT JOIN employees e ON e.id = t.assignee_id AND e.company_id = t.company_id
         LEFT JOIN users u ON u.id = e.user_id AND u.company_id = t.company_id
         WHERE t.company_id = ? ORDER BY t.id DESC LIMIT 5', [$companyId]
    ),
    'Objetivos' => Database::query(
        'SELECT o.title, o.status, o.created_at, u.name AS owner_name FROM objectives o
         LEFT JOIN employees e ON e.id = o.responsible_id AND e.company_id = o.company_id
         LEFT JOIN users u ON u.id = e.user_id AND u.company_id = o.company_id
         WHERE o.company_id = ? ORDER BY o.id DESC LIMIT 5', [$companyId]
    ),
    'Entregables' => Database::query(
        'SELECT d.title, d.status, COALESCE(d.submitted_at, d.reviewed_at) AS created_at, u.name AS owner_name FROM deliverables d
         LEFT JOIN employees e ON e.id = d.employee_id AND e.company_id = d.company_id
         LEFT JOIN users u ON u.id = e.user_id AND u.company_id = d.company_id
         WHERE d.company_id = ? ORDER BY d.id DESC LIMIT 5', [$companyId]
    ),
];

$active_page = 'saas_admin';
$page_title = 'Panorama: ' . $company['name'];
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
<div class="provider-overview">
  <?php if ($message = flash('success')): ?><div class="card" role="status" style="padding:14px 18px;color:#166534;background:#f0fdf4"><?= e($message) ?></div><?php endif; ?>
  <?php if ($message = flash('error')): ?><div class="card" role="alert" style="padding:14px 18px;color:#991b1b;background:#fef2f2"><?= e($message) ?></div><?php endif; ?>
  <div class="page-header">
    <div><span class="profile-eyebrow">PANEL DEL PROVEEDOR</span>
      <h1><?= e($company['name']) ?></h1>
      <p class="page-subtitle">Actividad y estructura de esta empresa, sin entrar a su cuenta.</p>
    </div>
    <a class="btn btn-ghost btn-small" href="saas-admin.php?tab=empresas"><i data-lucide="arrow-left"></i> Volver a empresas</a>
  </div>

  <section class="card provider-company-location" aria-labelledby="company-location-title">
    <div class="provider-company-location-intro"><span class="provider-company-location-icon" aria-hidden="true"><i data-lucide="building-2"></i></span><div><span class="profile-eyebrow">DATOS DE LA EMPRESA</span><h2 id="company-location-title">Perfil de la empresa</h2><p>Corrige el nombre, el contacto y la ubicación de esta empresa.</p></div></div>
    <details class="provider-company-location-editor"><summary><i data-lucide="pencil"></i> Editar datos de la empresa <i data-lucide="chevron-down" class="provider-company-location-chevron"></i></summary>
      <form method="post" action="actions/saas.php" class="provider-company-location-form">
        <?= csrf_field() ?><input type="hidden" name="action" value="update_profile"><input type="hidden" name="company_id" value="<?= $companyId ?>">
        <label class="form-group">Nombre<input class="form-input" name="name" maxlength="120" value="<?= e($company['name']) ?>" required></label>
        <label class="form-group">Correo de contacto<input class="form-input" type="email" name="email" maxlength="150" value="<?= e($company['email'] ?? '') ?>"></label>
        <label class="form-group">Teléfono<input class="form-input" type="tel" name="phone" maxlength="30" value="<?= e($company['phone'] ?? '') ?>"></label>
        <label class="form-group">Dirección<input class="form-input" name="address" maxlength="255" value="<?= e($company['address'] ?? '') ?>"></label>
        <label class="form-group">País<input class="form-input" name="country" maxlength="60" value="<?= e($company['country'] ?? '') ?>"></label>
        <label class="form-group">Sector<input class="form-input" name="sector" maxlength="80" value="<?= e($company['sector'] ?? '') ?>"></label>
        <div class="provider-company-location-actions"><button type="submit" class="btn btn-primary"><i data-lucide="check"></i> Guardar cambios</button></div>
      </form>
    </details>
  </section>

  <div class="provider-overview-info card">
    <div><span>Estado</span><strong><?= badge($company['status']) ?></strong></div>
    <div><span>Administrador de la empresa</span><strong><?= e($admin['name'] ?? 'Sin administrador') ?></strong><small><?= e($admin['email'] ?? '—') ?></small></div>
    <div><span>Contacto</span><strong><?= e($company['email'] ?: '—') ?></strong><small><?= e($company['phone'] ?: '') ?></small></div>
    <div><span>Alta</span><strong><?= fecha($company['created_at']) ?></strong><small><?= e($company['sector'] ?: 'Sin sector') ?><?= $company['country'] ? ' · ' . e($company['country']) : '' ?></small></div>
  </div>

  <div class="provider-overview-stats">
    <?php foreach ($totals as $label => $value): ?>
      <div class="card"><strong><?= $value ?></strong><span><?= e($label) ?></span></div>
    <?php endforeach; ?>
  </div>

  <div class="provider-overview-grid">
    <?php foreach ($progress as $type => $states): ?>
      <section class="card"><h2><?= e($type) ?></h2><div class="provider-status-list">
        <?php foreach ($states as $label => $value): ?><div><span><?= e($label) ?></span><strong><?= $value ?></strong></div><?php endforeach; ?>
      </div></section>
    <?php endforeach; ?>
  </div>

  <div class="provider-overview-grid provider-overview-detail">
    <section class="card"><h2>Departamentos</h2>
      <?php if (!$departments): ?><p class="text-muted">Todavía no han creado departamentos.</p><?php endif; ?>
      <?php foreach ($departments as $department): ?><div class="provider-overview-row"><strong<?= pm_department_attrs($department['name'] ?? null) ?>><?= e($department['name']) ?></strong><span><?= (int)$department['people'] ?> personas</span></div><?php endforeach; ?>
    </section>
    <?php foreach ($recent as $type => $items): ?>
      <section class="card"><h2>Últimos <?= e(mb_strtolower($type)) ?></h2>
        <?php if (!$items): ?><p class="text-muted">Todavía no hay registros.</p><?php endif; ?>
        <?php foreach ($items as $item): ?><div class="provider-overview-row"><div><strong><?= e($item['title']) ?></strong><small><?= e($item['owner_name'] ?: 'Sin responsable') ?><?= $item['created_at'] ? ' · ' . fecha($item['created_at']) : '' ?></small></div><?= badge($item['status']) ?></div><?php endforeach; ?>
      </section>
    <?php endforeach; ?>
  </div>
</div>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
