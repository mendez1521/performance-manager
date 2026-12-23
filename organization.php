<?php
/**
 * Organización - estructura jerárquica e información de la empresa.
 * Conectada a la base de datos real.
 */
require_once __DIR__ . '/includes/boot.php';
require_once __DIR__ . '/includes/branding.php';
require_login();
require_permission('organizacion.ver');

$user = $GLOBALS['current_user'];
$companyId = current_company_id();
require_scope(company_wide_scope() || managed_department_id() > 0);
$departmentScope = company_wide_scope() ? '' : ' AND d.id = '.managed_department_id();
$positionScope = company_wide_scope() ? '' : ' AND p.department_id = '.managed_department_id();

// ---- Jerarquía de roles (niveles reales de la BD) ----
$roles = Database::query(
    "SELECT * FROM roles WHERE is_company = 1 ORDER BY level DESC"
);

// ---- Super Admin (plataforma) ----
$superRole = Database::row("SELECT * FROM roles WHERE name = 'super_admin'");

// ---- Empresa actual ----
$company = Database::row(
    "SELECT c.*, p.name AS plan_name
     FROM companies c
     LEFT JOIN plans p ON p.id = c.plan_id
     WHERE c.id = ?",
    [$companyId]
);

// ---- Empleados totales ----
$orgEmployeeScope = employee_scope_sql('employees.id',false);
$totalEmployees = (int)Database::value("SELECT COUNT(*) FROM employees WHERE company_id = ? AND $orgEmployeeScope", [$companyId]);

// ---- Departamentos con sus empleados ----
$departments = Database::query(
    "SELECT d.id, d.name, d.description,
            mu.name AS manager_name,
            (SELECT COUNT(*) FROM employees e WHERE e.department_id = d.id) AS employee_count
     FROM departments d
     LEFT JOIN employees me ON me.id = d.manager_id
     LEFT JOIN users mu ON mu.id = me.user_id
     WHERE d.company_id = ?$departmentScope
     ORDER BY d.name ASC",
    [$companyId]
);

$deptEmployees = [];
foreach ($departments as $dept) {
    $deptEmployees[$dept['id']] = Database::query(
        "SELECT u.name, p.name AS position_name
         FROM employees e
         JOIN users u ON u.id = e.user_id
         LEFT JOIN positions p ON p.id = e.position_id
         WHERE e.company_id = ? AND e.department_id = ?
         ORDER BY u.name ASC",
        [$companyId, (int)$dept['id']]
    );
}

$countryName = (string)($company['country'] ?? '');
$countryList = json_decode((string)file_get_contents(__DIR__.'/assets/countries.json'), true) ?: [];
$countryIso = array_column($countryList, 'code', 'name')[$countryName] ?? '';
$countryHtml = '<span data-country-name="'.e($countryIso).'">'.e($countryName ?: '—').'</span>';
$statusKey = ['active'=>'ui.active','trial'=>'fix.trial','suspended'=>'fix.suspended',
    'cancelled'=>'fix.cancelled','canceled'=>'fix.cancelled','expired'=>'fix.expired',
    'inactive'=>'ui.inactive','pending'=>'fix.status_pending'][$company['status'] ?? 'trial'] ?? null;
$active_page = 'organization';
$page_title = 'Organización';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="page-header">
        <div>
          <h1>Organización</h1>
          <p class="page-subtitle">Estructura, equipo e información de tu empresa</p>
        </div>
      </div>

      <?php if ($f = flash('success')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#dcfce7;color:#16a34a;border-radius:10px;padding:12px;display:block"><?= e($f) ?></div>
      <?php endif; ?>
      <?php if ($err = flash('error')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#fee2e2;color:#dc2626;border-radius:10px;padding:12px;display:block"><?= e($err) ?></div>
      <?php endif; ?>

      <!-- ===== Hero ===== -->
      <div class="org-hero">
        <div class="org-hero-icon"><i data-lucide="building-2"></i></div>
        <div class="org-hero-info">
          <h1><?= e($company['name'] ?? 'Mi empresa') ?></h1>
          <div class="org-hero-meta">
            <span><i data-lucide="map-pin" style="width:14px;height:14px"></i> <?= $countryHtml ?></span>
            <?php if (!empty($company['sector'])): ?>
              <span><i data-lucide="briefcase" style="width:14px;height:14px"></i> <?= e($company['sector']) ?></span>
            <?php endif; ?>
            <span class="badge badge-primary"><?= e($company['plan_name'] ?: 'Sin plan') ?></span>
            <span class="badge <?= $company['status'] === 'active' ? 'badge-success' : 'badge-warning' ?>"><?php if ($statusKey): ?><span data-pm-key="<?= $statusKey ?>"><?= e(pm_text($statusKey)) ?></span><?php else: ?><?= e(ucfirst($company['status'])) ?><?php endif; ?></span>
          </div>
        </div>
      </div>

      <!-- ===== Stats ===== -->
      <div class="org-stats">
        <div class="org-stat">
          <div class="org-stat-value"><?= $totalEmployees ?></div>
          <div class="org-stat-label">Empleados</div>
        </div>
        <div class="org-stat">
          <div class="org-stat-value"><?= count($departments) ?></div>
          <div class="org-stat-label">Departamentos</div>
        </div>
        <div class="org-stat">
          <div class="org-stat-value"><?= count($roles) ?></div>
          <div class="org-stat-label">Roles</div>
        </div>
        <div class="org-stat">
          <div class="org-stat-value"><?= e($company['plan_name'] ?? '—') ?></div>
          <div class="org-stat-label">Plan actual</div>
        </div>
      </div>

      <!-- ===== Roles + Info ===== -->
      <div class="dashboard-grid">
        <!-- Jerarquía de roles -->
        <div class="card">
          <div class="card-header">
            <h3>Jerarquía de roles</h3>
            <span class="badge badge-secondary"><?= count($roles) ?> roles</span>
          </div>
          <?php if ($roles): ?>
            <div class="org-role-list">
              <?php foreach ($roles as $i => $role):
                $orgPalette = company_palette(current_company_id());
                $colors = [$orgPalette['primary'],$orgPalette['accent'],'#0891b2','#d97706','#16a34a','#dc2626'];
                $color = $colors[$i % count($colors)];
                $isTop = $i === 0;
              ?>
                <div class="org-role-item">
                  <div class="org-role-dot" style="background:<?= $color ?>"></div>
                  <div class="org-role-info">
                    <strong><?= pm_role_caption((string)$role['label']) ?></strong>
                    <span><?= e($role['description'] ?? 'Rol de empresa') ?></span>
                  </div>
                  <span class="org-role-level<?= $isTop ? ' top' : '' ?>">Nivel <?= (int)$role['level'] + 1 ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <div class="org-empty"><i data-lucide="shield" style="width:32px;height:32px;margin:0 auto 10px;display:block;opacity:.4"></i>No hay roles definidos.</div>
          <?php endif; ?>

          <?php if ($superRole): ?>
            <div style="margin-top:18px;display:flex;align-items:center;gap:14px;border:1px solid #dbeafe;border-radius:12px;padding:14px 16px;background:#eff6ff">
              <div class="org-role-dot" style="background:var(--primary);width:10px;height:10px;flex-shrink:0"></div>
              <div style="flex:1;min-width:0">
                <strong style="font-size:14px;display:block"><?= pm_role_caption((string)$superRole['label']) ?></strong>
                <span style="font-size:12px;color:#64748b">Control total de la plataforma SaaS</span>
              </div>
              <span class="badge badge-primary">Plataforma</span>
            </div>
          <?php endif; ?>
        </div>

        <!-- Datos de la empresa -->
        <div class="card">
          <div class="card-header">
            <h3>Datos de la empresa</h3>
            <a href="settings.php" class="link-sm">Editar</a>
          </div>
          <div style="display:flex;flex-direction:column;gap:14px">
            <div>
              <div style="font-size:11px;text-transform:uppercase;color:#94a3b8;font-weight:700;letter-spacing:.5px;margin-bottom:4px">Nombre</div>
              <div style="font-size:15px;font-weight:600;color:var(--ink)"><?= e($company['name'] ?? '—') ?></div>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
              <div>
                <div style="font-size:11px;text-transform:uppercase;color:#94a3b8;font-weight:700;letter-spacing:.5px;margin-bottom:4px">País</div>
                <div style="font-size:14px;color:#475569"><?= $countryHtml ?></div>
              </div>
              <div>
                <div style="font-size:11px;text-transform:uppercase;color:#94a3b8;font-weight:700;letter-spacing:.5px;margin-bottom:4px">Sector</div>
                <div style="font-size:14px;color:#475569"><?= e($company['sector'] ?? '—') ?></div>
              </div>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px">
              <div>
                <div style="font-size:11px;text-transform:uppercase;color:#94a3b8;font-weight:700;letter-spacing:.5px;margin-bottom:4px">Plan</div>
                <div style="font-size:14px;font-weight:600;color:var(--ink)"><?= e($company['plan_name'] ?? '—') ?></div>
              </div>
              <div>
                <div style="font-size:11px;text-transform:uppercase;color:#94a3b8;font-weight:700;letter-spacing:.5px;margin-bottom:4px">Estado</div>
                <div><?= badge($company['status'] ?? 'trial') ?></div>
              </div>
            </div>
            <?php if (!empty($company['email'])): ?>
              <div>
                <div style="font-size:11px;text-transform:uppercase;color:#94a3b8;font-weight:700;letter-spacing:.5px;margin-bottom:4px">Contacto</div>
                <div style="font-size:14px;color:#475569"><?= e($company['email']) ?></div>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- ===== Departamentos ===== -->
      <form data-live-filter method="get" style="margin-top:20px"><label><input type="checkbox" name="secondary" value="1" <?= !empty($_GET['secondary'])?'checked':'' ?>> Mostrar asignaciones secundarias</label> <button class="btn btn-small" type="submit">Actualizar vista</button></form>
      <?php if (!empty($_GET['secondary'])): ?>
      <div class="card" style="padding:16px;margin-top:16px"><h3>Personas y asignaciones</h3>
      <?php foreach (Database::query('SELECT e.id,u.name FROM employees e LEFT JOIN users u ON u.id=e.user_id AND u.company_id=e.company_id WHERE '.employee_scope_sql('e.id',false).' ORDER BY u.name') as $person): ?>
      <div style="padding:12px;border-bottom:1px solid #e2e8f0"><strong><?= e($person['name']) ?></strong>
      <?php foreach (assignment_display_rows($person['id']) as $assignment): if (!company_wide_scope() && !can_manage_department($assignment['department_id'])) continue; ?><p><?php if ($assignment['is_primary']): ?>★ <span data-pm-key="ui.primary"><?= e(pm_text('ui.primary')) ?></span> · <?php endif; ?><span<?= pm_department_attrs($assignment['department_name'] ?: 'Sin departamento') ?>><?= e($assignment['department_name'] ?: 'Sin departamento') ?></span> — <?= pm_role_caption($assignment['position_name'] ?: 'Sin puesto') ?> · <?= e($assignment['allocation_percent']) ?>% <?= badge($assignment['status']) ?></p><?php endforeach; ?></div>
      <?php endforeach; ?></div>
      <?php else: ?>
      <div class="card" style="margin-top:22px">
        <div class="card-header">
          <h3>Departamentos y equipos</h3>
          <div style="display:flex;align-items:center;gap:12px">
            <span class="badge badge-info"><?= count($departments) ?> departamento<?= count($departments) !== 1 ? 's' : '' ?></span>
            <a href="departments.php" class="link-sm">Gestionar →</a>
          </div>
        </div>
        <?php if (!$departments): ?>
          <div class="org-empty">
            <i data-lucide="boxes" style="width:36px;height:36px;margin:0 auto 12px;display:block;opacity:.35"></i>
            <strong>Sin departamentos</strong><br>
            <span style="font-size:13px">La empresa aún no tiene departamentos creados.</span>
          </div>
        <?php else: ?>
          <div class="objectives-grid">
            <?php foreach ($departments as $dept): ?>
              <?php $team = $deptEmployees[$dept['id']] ?? []; ?>
              <div class="org-dept-card">
                <div class="org-dept-bar"></div>
                <div class="org-dept-header">
                  <span<?= pm_department_attrs($dept['name'] ?? null) ?> class="org-dept-name"><?= e($dept['name']) ?></span>
                  <span class="org-dept-count"><?= (int)$dept['employee_count'] ?> emp.</span>
                </div>
                <?php if ($dept['description']): ?>
                  <p style="font-size:13px;color:#64748b;margin:0 0 12px;line-height:1.5"><?= e($dept['description']) ?></p>
                <?php endif; ?>
                <?php if ($dept['manager_name']): ?>
                  <div class="org-dept-manager">
                    <i data-lucide="user" style="width:14px;height:14px;color:var(--primary)"></i>
                    <span>Responsable: <strong><?= e($dept['manager_name']) ?></strong></span>
                  </div>
                <?php endif; ?>
                <?php if ($team): ?>
                  <div class="org-dept-team">
                    <?php foreach ($team as $member): ?>
                      <?php $initials = mb_strtoupper(mb_substr($member['name'],0,1)); ?>
                      <div class="org-member">
                        <div class="org-member-avatar"><?= $initials ?></div>
                        <div class="org-member-info">
                          <div class="org-member-name"><?= e($member['name']) ?></div>
                          <div class="org-member-role"><?= pm_role_caption($member['position_name'] ?: 'Colaborador') ?></div>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php else: ?>
                  <div class="org-empty" style="padding:16px 0;font-size:12px">
                    <i data-lucide="user-x" style="width:18px;height:18px;margin:0 auto 6px;display:block;opacity:.35"></i>
                    Sin integrantes asignados
                  </div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
<?php endif; require_once __DIR__ . '/partials/footer.php'; ?>

