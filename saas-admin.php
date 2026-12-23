<?php
/**
 * Panel del proveedor - super administrador de toda la plataforma.
 * No filtra por company_id: ve el alta de empresas, las solicitudes que llegan
 * desde la web publica y el estado de acceso de cada cliente.
 *
 * Modelo de negocio: la empresa no se registra sola. Solicita informacion y el
 * proveedor crea la empresa con su usuario administrador. El administrador de
 * la empresa es quien reparte despues las cuentas de sus colaboradores.
 */
require_once __DIR__ . '/includes/boot.php';
require_super_admin();

onboarding_ensure_schema();

$user = $GLOBALS['current_user'];

// ---- Solicitudes de informacion (web publica) ----
$requests = Database::query(
    "SELECT r.*, c.name AS company_created
     FROM company_requests r
     LEFT JOIN companies c ON c.id = r.company_id
     ORDER BY FIELD(r.status, 'new', 'in_review', 'converted', 'discarded'), r.created_at DESC"
);

// ---- Empresas (globales) ----
$companies = Database::query(
    "SELECT c.*,
            (SELECT COUNT(*) FROM users u WHERE u.company_id = c.id) AS user_count,
            (SELECT u.email FROM users u WHERE u.company_id = c.id AND u.is_active = 1 ORDER BY u.id LIMIT 1) AS admin_email,
            (SELECT s.ends_at FROM subscriptions s WHERE s.company_id = c.id ORDER BY s.id DESC LIMIT 1) AS sub_ends
     FROM companies c
     ORDER BY c.created_at DESC"
);


// ---- Stats ----
$totalCompanies   = (int)Database::value('SELECT COUNT(*) FROM companies');
$activeCompanies  = (int)Database::value("SELECT COUNT(*) FROM companies WHERE status = 'active'");
$blockedCompanies = (int)Database::value("SELECT COUNT(*) FROM companies WHERE status IN ('suspended','inactive')");
$demoCompanies    = (int)Database::value('SELECT COUNT(*) FROM companies WHERE is_demo = 1');
$newRequests      = (int)Database::value("SELECT COUNT(*) FROM company_requests WHERE status IN ('new','in_review')");
$totalUsers       = (int)Database::value('SELECT COUNT(*) FROM users');
$initialTab = ($_GET['tab'] ?? '') === 'empresas' ? 'empresas' : 'solicitudes';

$active_page = 'saas_admin';
$page_title  = 'Panel del proveedor';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';

/** Etiqueta de un estado de solicitud. */
function request_status_label($status)
{
    $map = [
        'new'       => ['Nueva', 'badge-primary'],
        'in_review' => ['En revisión', 'badge-warning'],
        'converted' => ['Convertida', 'badge-success'],
        'discarded' => ['Descartada', 'badge-secondary'],
    ];
    $r = $map[$status] ?? ['—', 'badge-secondary'];
    return '<span class="badge ' . $r[1] . '">' . $r[0] . '</span>';
}

/** Etiqueta del interés principal que declaró quien envió la solicitud. */
function request_interest_label($interest)
{
    $map = [
        'informacion'  => ['Información', 'badge-secondary'],
        'demostracion' => ['Demo', 'badge-primary'],
        'propuesta'    => ['Propuesta', 'badge-success'],
    ];
    $r = $map[$interest] ?? ['—', 'badge-secondary'];
    return '<span class="badge ' . $r[1] . '">' . $r[0] . '</span>';
}
?>
      <div class="page-header">
        <div>
          <h1>Panel del proveedor</h1>
          <p class="page-subtitle">Gestiona solicitudes, empresas y condiciones de acceso desde un solo lugar.</p>
        </div>
<div class="page-actions">
          <span class="badge-admin" style="background:#fdf2f8;color:#be185d;padding:5px 12px;border-radius:20px;font-size:11px;font-weight:900">PROVEEDOR</span>
        </div>
      </div>

      <?php if ($f = flash('success')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#dcfce7;color:#16a34a;border-radius:10px;padding:12px;display:block"><?= e($f) ?></div>
      <?php endif; ?>
      <?php if ($err = flash('error')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#fee2e2;color:#dc2626;border-radius:10px;padding:12px;display:block"><?= e($err) ?></div>
      <?php endif; ?>

      <div class="saas-tabs" style="display:flex;gap:6px;margin-bottom:24px;background:#fff;border:1px solid #e2e8f0;padding:6px;border-radius:12px;width:max-content;flex-wrap:wrap">
        <button class="tab <?= $initialTab === 'solicitudes' ? 'active' : '' ?>" onclick="switchTab('solicitudes',this)">Solicitudes<?= $newRequests ? ' (' . $newRequests . ')' : '' ?></button>
        <a class="tab" href="company-create.php">Crear empresa</a>
        <button class="tab <?= $initialTab === 'empresas' ? 'active' : '' ?>" onclick="switchTab('empresas',this)">Empresas</button>
        <button class="tab" onclick="switchTab('contacto',this)">Contacto</button>
      </div>

      <!-- SOLICITUDES -->
      <section class="saas-section <?= $initialTab === 'solicitudes' ? 'active' : '' ?>" id="sec-solicitudes" style="display:<?= $initialTab === 'solicitudes' ? 'block' : 'none' ?>">
        <div class="stats-cards" style="margin-bottom:22px">
          <div class="stat-card">
            <div class="stat-icon blue"><i data-lucide="building-2"></i></div>
            <div class="stat-info">
              <span class="stat-value"><?= $totalCompanies ?></span>
              <span class="stat-label">Empresas creadas</span>
            </div>
            <span class="stat-trend up"><?= $activeCompanies ?> operando</span>
          </div>
          <div class="stat-card">
            <div class="stat-icon green"><i data-lucide="users"></i></div>
            <div class="stat-info">
              <span class="stat-value"><?= $totalUsers ?></span>
              <span class="stat-label">Usuarios en la plataforma</span>
            </div>
            <span class="stat-trend up">En todas las empresas</span>
          </div>
          <div class="stat-card">
            <div class="stat-icon orange"><i data-lucide="lock"></i></div>
            <div class="stat-info">
              <span class="stat-value"><?= $blockedCompanies ?></span>
              <span class="stat-label">Sin acceso</span>
            </div>
            <span class="stat-trend warn">Suspendidas o dadas de baja</span>
          </div>
          <div class="stat-card">
            <div class="stat-icon purple"><i data-lucide="eye"></i></div>
            <div class="stat-info">
              <span class="stat-value"><?= $demoCompanies ?></span>
              <span class="stat-label">Cuentas demo</span>
            </div>
            <span class="stat-trend up">Para prospectos</span>
          </div>
        </div>

        <div class="card" style="padding:0">
          <div class="table-responsive">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Empresa</th>
                  <th>Contacto</th>
                  <th>Interés</th>
                  <th>Sector</th>
                  <th>Tamaño</th>
                  <th>Mensaje</th>
                  <th>Estado</th>
                  <th>Recibida</th>
                  <th>Acciones</th>
                </tr>
              </thead>
              <tbody>
                <?php if (!$requests): ?>
                  <tr><td colspan="9" class="text-muted">Todavía no ha llegado ninguna solicitud.</td></tr>
                <?php endif; ?>
                <?php foreach ($requests as $r): ?>
                  <tr>
                    <td class="cell-user">
                      <div class="avatar avatar-sm"><?= e(initials($r['company_name'])) ?></div>
                      <div><strong><?= e($r['company_name']) ?></strong><small class="text-muted">#<?= (int)$r['id'] ?></small></div>
                    </td>
                    <td><?= e($r['contact_name']) ?><br><small class="text-muted"><?= e($r['email']) ?></small><?= $r['phone'] ? '<br><small class="text-muted">' . e($r['phone']) . '</small>' : '' ?></td>
                    <td><?= request_interest_label($r['interest'] ?? '') ?></td>
                    <td><?= e($r['sector'] ?: '—') ?><?= $r['country'] ? '<br><small class="text-muted">' . e($r['country']) . '</small>' : '' ?></td>
                    <td><?= $r['employees_estimate'] ? (int)$r['employees_estimate'] . ' aprox.' : '—' ?></td>
                    <td style="max-width:220px"><small><?= e($r['message'] ?: '—') ?></small></td>
                    <td><?= request_status_label($r['status']) ?></td>
                    <td><small class="text-muted"><?= fecha($r['created_at'], 'd M Y') ?></small></td>
                    <td>
                      <?php if ($r['status'] === 'converted'): ?>
                        <small class="text-muted"><?= e($r['company_created'] ?: 'Empresa #' . (int)$r['company_id']) ?></small>
                      <?php else: ?>
                        <div style="display:flex;gap:6px;flex-wrap:wrap">
                          <?php if ($r['status'] === 'new'): ?>
                            <form method="post" action="actions/saas.php" style="margin:0">
                              <?= csrf_field() ?>
                              <input type="hidden" name="action" value="request_status">
                              <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
                              <input type="hidden" name="status" value="in_review">
                              <button type="submit" class="btn btn-ghost btn-small"><i data-lucide="eye"></i> Revisar</button>
                            </form>
                          <?php endif; ?>
                          <form method="post" action="actions/saas.php" style="margin:0"
                                onsubmit="return confirm('¿Descartar esta solicitud?')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="request_status">
                            <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
                            <input type="hidden" name="status" value="discarded">
                            <button type="submit" class="btn btn-ghost btn-small" style="color:#dc2626" aria-label="Descartar la solicitud #<?= (int)$r['id'] ?>"><i data-lucide="x"></i></button>
                          </form>
                        </div>

                        <details style="margin-top:8px">
                          <summary style="cursor:pointer;font-size:12px;font-weight:700;color:var(--purple)">Seguimiento</summary>
                          <?php if (trim((string)$r['notes']) !== ''): ?>
                            <p style="margin:10px 0 0;font-size:12px;color:#475569;white-space:pre-wrap"><?= e($r['notes']) ?></p>
                          <?php endif; ?>
                          <form method="post" action="actions/saas.php" style="margin-top:10px;display:grid;gap:8px;min-width:260px">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="request_status">
                            <input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>">
                            <input type="hidden" name="status" value="<?= e($r['status'] === 'new' ? 'in_review' : $r['status']) ?>">
                            <div class="form-group" style="margin:0">
                              <label for="nota-<?= (int)$r['id'] ?>">Notas de seguimiento</label>
                              <textarea id="nota-<?= (int)$r['id'] ?>" name="notes" class="form-input" rows="3" maxlength="2000"
                                        placeholder="Con quién hablaste, qué te piden, siguiente paso..."><?= e($r['notes'] ?? '') ?></textarea>
                            </div>
                            <button type="submit" class="btn btn-ghost btn-small">Guardar notas</button>
                          </form>
                        </details>

                        <a class="btn btn-primary btn-small" href="company-create.php?request_id=<?= (int)$r['id'] ?>">Crear empresa desde solicitud</a>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- EMPRESAS -->
      <section class="saas-section <?= $initialTab === 'empresas' ? 'active' : '' ?>" id="sec-empresas" style="display:<?= $initialTab === 'empresas' ? 'block' : 'none' ?>">
        <p class="company-form-notice">Tarifa acordada por teléfono. Administra aquí el acceso de cada empresa: activar, suspender por falta de pago o reactivar. La suspensión conserva todos sus datos.</p>
        <div style="display:flex;justify-content:flex-end;margin-bottom:14px">
          <form method="post" action="actions/saas.php" style="margin:0"
                onsubmit="return confirm('¿Verificar las pruebas gratuitas que ya vencieron?')">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="sync">
            <button type="submit" class="btn btn-ghost btn-small"><i data-lucide="refresh-cw"></i> Verificar pruebas vencidas</button>
          </form>
        </div>
        <div class="card" style="padding:0">
          <div class="table-responsive">
            <table class="data-table">
              <thead>
                <tr>
                  <th>Empresa</th>
                  <th>Usuarios</th>
                  <th>Administrador</th>
                  <th>Acceso</th>
                  <th>Alta / prueba</th>
                  <th>Acciones</th>
                </tr>
              </thead>
              <tbody>
                <?php if (!$companies): ?>
                  <tr><td colspan="6" class="text-muted">No hay empresas registradas.</td></tr>
                <?php endif; ?>
                <?php foreach ($companies as $c):
                    $isBlocked = in_array($c['status'], ['suspended', 'inactive'], true);
                    $isLive    = in_array($c['status'], ['active', 'trial'], true);
                ?>
                  <tr>
                    <td class="cell-user">
                      <div class="avatar avatar-sm"><?= e(initials($c['name'])) ?></div>
                      <div>
                        <strong><?= e($c['name']) ?></strong>
                        <?php if ((int)$c['is_demo'] === 1): ?>
                          <small style="color:var(--purple)"> · cuenta demo</small>
                        <?php endif; ?>
                        <small class="text-muted">#<?= (int)$c['id'] ?></small>
                      </div>
                    </td>
                    <td><?= (int)$c['user_count'] ?></td>
                    <td><small><?= e($c['admin_email'] ?: '—') ?></small></td>
                    <td><?= badge($c['status']) ?></td>
                    <td><small class="text-muted"><?= fecha($c['created_at']) ?><?= $c['sub_ends'] ? ' · prueba hasta ' . fecha($c['sub_ends']) : '' ?></small></td>
                    <td>
                      <div style="display:flex;gap:6px;flex-wrap:wrap">
                        <a class="btn btn-primary btn-small" href="company-overview.php?id=<?= (int)$c['id'] ?>"><i data-lucide="eye"></i> Ver panorama</a>
                        <?php if ($isBlocked): ?>
                          <form method="post" action="actions/saas.php" style="margin:0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="resume">
                            <input type="hidden" name="company_id" value="<?= (int)$c['id'] ?>">
                            <button type="submit" class="btn btn-ghost btn-small" style="color:#16a34a"><i data-lucide="play"></i> Reactivar</button>
                          </form>
                        <?php else: ?>
                          <form method="post" action="actions/saas.php" style="margin:0"
                                onsubmit="return confirm('¿Suspender por falta de pago? Se bloqueará el acceso de sus usuarios hasta reactivarla. Sus datos se conservarán.')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="suspend">
                            <input type="hidden" name="company_id" value="<?= (int)$c['id'] ?>">
                            <button type="submit" class="btn btn-ghost btn-small" style="color:#b45309"><i data-lucide="pause"></i> Suspender por falta de pago</button>
                          </form>
                        <?php endif; ?>

                        <?php if ($c['status'] === 'pending'): ?>
                          <form method="post" action="actions/saas.php" style="margin:0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="activate">
                            <input type="hidden" name="company_id" value="<?= (int)$c['id'] ?>">
                            <button type="submit" class="btn btn-ghost btn-small" style="color:#16a34a"><i data-lucide="check"></i> Activar</button>
                          </form>
                        <?php endif; ?>

                        <?php if ($isLive): ?>
                          <form method="post" action="actions/saas.php" style="margin:0"
                                onsubmit="return confirm('¿Dar de baja esta empresa? Perderá el acceso a todos sus datos.')">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="cancel">
                            <input type="hidden" name="company_id" value="<?= (int)$c['id'] ?>">
                            <button type="submit" class="btn btn-ghost btn-small" style="color:#dc2626"><i data-lucide="x"></i> Dar de baja</button>
                          </form>
                        <?php endif; ?>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </section>

      <!-- CONTACTO -->
      <section class="saas-section" id="sec-contacto">
        <div class="card" style="max-width:680px">
          <h2 style="margin-bottom:6px">Datos de contacto</h2>
          <p class="text-muted" style="margin-bottom:20px">Estos datos se muestran en la página pública de contacto de la plataforma (contact.php). Déjalos vacíos si aún no quieres mostrarlos.</p>
          <form method="post" action="actions/saas.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="contact">
            <div class="form-group">
              <label>Correo de contacto</label>
              <input type="email" name="contact_email" class="form-input" value="<?= e((string)(get_setting('contact_email') ?: '')) ?>" placeholder="contacto@tuempresa.com">
            </div>
            <div class="form-group">
              <label>Teléfono</label>
              <input type="tel" name="contact_phone" class="form-input" value="<?= e((string)(get_setting('contact_phone') ?: '')) ?>" placeholder="+00 000 000 000">
            </div>
            <div class="form-group">
              <label>Dirección</label>
              <input type="text" name="contact_address" class="form-input" value="<?= e((string)(get_setting('contact_address') ?: '')) ?>" placeholder="Calle 123, Ciudad, País">
            </div>
            <div class="form-actions">
              <button type="submit" class="btn btn-primary btn-small">Guardar datos de contacto</button>
            </div>
          </form>
        </div>
      </section>

<?php require_once __DIR__ . '/partials/footer.php'; ?>
