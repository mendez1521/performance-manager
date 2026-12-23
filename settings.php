<?php
/**
 * Configuración - perfil de usuario y datos de la empresa.
 */
require_once __DIR__ . '/includes/boot.php';
require_once __DIR__ . '/includes/report_images.php';
require_once __DIR__ . '/includes/branding.php';
require_login();

$user = $GLOBALS['current_user'];
$companyId = current_company_id();

// Las secciones administrativas se muestran solo según el nivel real:
//  - Empresa y Departamentos: esquemas de gestión con configuracion.ver (gestor+).
//  - Metodología de puntaje: solo quien puede gestionarlos (ejecutivo+).
$tier = level_tier();
$cfgView  = in_array($tier, ['gestor', 'ejecutivo', 'super'], true) && can('configuracion.ver');
$cfgAdmin = can('configuracion.gestionar');
$canEditCompany = $cfgAdmin && $companyId > 0 && (int)($user['company_id'] ?? 0) === $companyId;

$company = Database::row("SELECT * FROM companies WHERE id = $companyId");

$departments = Database::query(
    "SELECT d.*, (SELECT COUNT(*) FROM employees e WHERE e.department_id = d.id) AS employee_count
     FROM departments d WHERE d.company_id = $companyId ORDER BY d.name"
);


$scoring = scoring_config($companyId);
$scoringWeights = scoring_weights($companyId);

$active_page = 'settings';
$page_title = 'Configuración';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="page-header">
        <div>
<h1>Configuración</h1>
          <p class="page-subtitle"><?= $cfgAdmin ? 'Administra tu empresa y preferencias' : ($cfgView ? 'Tu empresa y estructura organizacional' : 'Tu perfil y preferencias de cuenta') ?></p>
        </div>
      </div>

      <?php if ($f = flash('success')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#dcfce7;color:#16a34a;border-radius:10px;padding:12px;display:block"><?= e($f) ?></div>
      <?php endif; ?>
      <?php if ($err = flash('error')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#fee2e2;color:#dc2626;border-radius:10px;padding:12px;display:block"><?= e($err) ?></div>
      <?php endif; ?>

      <div class="settings-layout">
<nav class="settings-nav">
          <a href="#perfil" class="settings-nav-link active">Perfil</a>
          <a href="#seguridad" class="settings-nav-link">Seguridad</a>
          <?php if ($cfgView): ?>
          <a href="#empresa" class="settings-nav-link">Empresa</a>
          <?php if ($cfgAdmin): ?><a href="#apariencia" class="settings-nav-link">Apariencia</a><?php endif; ?>
          <a href="#departamentos" class="settings-nav-link">Departamentos</a>
          <?php endif; ?>
          <?php if ($cfgAdmin): ?>
          <a href="#metodologia" class="settings-nav-link">Metodología de puntaje</a>
          <?php endif; ?>
        </nav>

        <div class="settings-content">
          <section class="settings-section" id="perfil">
            <h2>Perfil</h2>
            <p class="text-muted">Información de tu cuenta de usuario</p>
            <div class="card settings-card">
              <form method="post" action="actions/settings.php">
              <?= csrf_field() ?>
                <div class="form-row">
                  <div class="form-group">
                    <label>Nombre</label>
                    <input type="text" class="form-input" name="name" value="<?= e($user['name']) ?>" required>
                  </div>
                  <div class="form-group">
                    <label>Correo electrónico</label>
                    <input type="email" class="form-input" name="email" value="<?= e($user['email']) ?>" required>
                  </div>
                </div>
                <div class="form-actions">
                  <button class="btn btn-primary btn-small" type="submit">Guardar perfil</button>
                </div>
              </form>
            </div>
          </section>

          <section class="settings-section" id="seguridad">
            <h2>Seguridad de la cuenta</h2>
            <p class="text-muted">Cambia tu contraseña cuando lo necesites. Solo tú conoces la actual.</p>
            <div class="card settings-card">
              <form method="post" action="actions/change-password.php" class="password-change-form">
                <?= csrf_field() ?>
                <div class="form-group"><label for="current-password">Contraseña actual</label><input id="current-password" type="password" name="current_password" class="form-input" autocomplete="current-password" required></div>
                <div class="form-row"><div class="form-group"><label for="new-password">Nueva contraseña</label><input id="new-password" type="password" name="new_password" class="form-input" autocomplete="new-password" minlength="8" maxlength="128" required><small>Mínimo 8 caracteres.</small></div><div class="form-group"><label for="confirm-password">Confirmar nueva contraseña</label><input id="confirm-password" type="password" name="confirm_password" class="form-input" autocomplete="new-password" minlength="8" maxlength="128" required></div></div>
                <div class="form-actions"><button class="btn btn-primary btn-small" type="submit"><i data-lucide="key-round"></i> Cambiar mi contraseña</button></div>
              </form>
            </div>
          </section>

<?php if ($cfgView): ?>

          <section class="settings-section" id="empresa">
            <h2>Empresa</h2>
            <p class="text-muted"><?= $canEditCompany ? 'Actualiza el logo, el nombre y los datos de contacto de tu organización.' : 'Información general de tu organización.' ?></p>
            <div class="card settings-card">
              <?php if ($company): ?>
                <div class="report-image-setting">
                  <?php if ($logoUrl = report_image_url($company['logo'] ?? '', 'company')): ?>
                    <img src="<?= e($logoUrl) ?>" alt="Logo de <?= e($company['name']) ?>" class="company-logo-preview">
                  <?php else: ?><span class="company-logo-placeholder"><i data-lucide="building-2"></i></span><?php endif; ?>
                  <div><strong>Logo de la empresa</strong><p class="text-muted">Se mostrará en el menú del panel y en los reportes de esta empresa.</p>
                    <?php if ($imageFeedback = flash('company_image_feedback')): ?>
                      <p class="image-upload-feedback <?= $imageFeedback['type'] === 'success' ? 'is-success' : 'is-error' ?>" role="<?= $imageFeedback['type'] === 'success' ? 'status' : 'alert' ?>"><?= e($imageFeedback['message']) ?></p>
                    <?php endif; ?>
                    <?php if ($canEditCompany): ?><form method="post" action="actions/report_image.php?kind=company" enctype="multipart/form-data" class="report-image-form">
                      <?= csrf_field() ?><input type="hidden" name="kind" value="company">
                      <input type="file" name="image" accept="image/jpeg,image/png,image/webp" required aria-label="Elegir logo de la empresa">
                      <button type="submit" class="btn btn-primary btn-small">Actualizar logo</button>
                    </form><?php endif; ?>
                    <small class="text-muted">JPG, PNG o WebP · máximo 2 MB</small>
                  </div>
                </div>
                <?php if ($canEditCompany): ?><form class="company-profile-form" method="post" action="actions/company_profile.php"><?= csrf_field() ?><?php else: ?><div class="company-profile-form"><?php endif; ?>
                  <div class="form-group"><label for="company-name">Nombre de la empresa</label><input id="company-name" type="text" name="name" class="form-input" maxlength="120" value="<?= e($company['name']) ?>" required <?= $canEditCompany ? '' : 'readonly' ?>></div>
                  <div class="form-row"><div class="form-group"><label for="company-email">Correo de contacto</label><input id="company-email" type="email" name="email" class="form-input" maxlength="150" value="<?= e($company['email'] ?? '') ?>" <?= $canEditCompany ? '' : 'readonly' ?>></div><div class="form-group"><label for="company-phone">Teléfono</label><input id="company-phone" type="tel" name="phone" class="form-input" maxlength="30" value="<?= e($company['phone'] ?? '') ?>" <?= $canEditCompany ? '' : 'readonly' ?>></div></div>
                  <div class="form-group"><label for="company-address">Dirección</label><input id="company-address" type="text" name="address" class="form-input" maxlength="255" value="<?= e($company['address'] ?? '') ?>" <?= $canEditCompany ? '' : 'readonly' ?>></div>
                  <div class="form-row"><div class="form-group"><label for="company-country">País</label><input id="company-country" type="text" name="country" class="form-input" maxlength="60" value="<?= e($company['country'] ?? '') ?>" <?= $canEditCompany ? '' : 'readonly' ?>></div><div class="form-group"><label for="company-sector">Sector</label><input id="company-sector" type="text" name="sector" class="form-input" maxlength="80" value="<?= e($company['sector'] ?? '') ?>" <?= $canEditCompany ? '' : 'readonly' ?>></div></div>
                  <?php if ($canEditCompany): ?><div class="form-actions"><button class="btn btn-primary btn-small" type="submit"><i data-lucide="save"></i> Guardar datos de la empresa</button></div><?php endif; ?>
                <?= $canEditCompany ? '</form>' : '</div>' ?>
              <?php else: ?>
                <p class="text-muted">No hay información de empresa registrada.</p>
              <?php endif; ?>
            </div>
          </section>

          <?php if ($cfgAdmin): $palette = company_palette($companyId); ?>
          <section class="settings-section" id="apariencia">
            <h2>Apariencia del panel</h2>
            <p class="text-muted">Elige cada color por separado y mira el resultado en el panel al instante. El fondo permanece blanco. Pulsa Guardar paleta para conservarlo. El logo se cambia en Empresa.</p>
            <div class="card settings-card palette-card">
              <form method="post" action="actions/company_brand.php" data-palette-form>
                <?= csrf_field() ?>
                <div class="palette-grid">
                  <label class="palette-field"><span><strong>Color principal</strong><small>Enlaces, iconos, selección y reportes</small></span><input type="color" name="brand_color" value="<?= e($palette['primary']) ?>" aria-label="Color principal"><output><?= e($palette['primary']) ?></output></label>
                  <label class="palette-field"><span><strong>Botones principales</strong><small>Acciones como Guardar y Crear</small></span><input type="color" name="button_color" value="<?= e($palette['button']) ?>" aria-label="Color de botones"><output><?= e($palette['button']) ?></output></label>
                  <label class="palette-field"><span><strong>Color secundario</strong><small>Detalles de apoyo del panel</small></span><input type="color" name="accent_color" value="<?= e($palette['accent']) ?>" aria-label="Color secundario"><output><?= e($palette['accent']) ?></output></label>
                </div>
                <div class="palette-preview" data-palette-preview aria-label="Vista previa de la paleta">
                  <div class="palette-preview-card"><span class="palette-preview-icon">◆</span><div><strong>Vista previa</strong><small>Así se combinan los colores elegidos</small></div><span class="palette-preview-accent">●</span></div>
                  <span class="palette-preview-button">Botón principal</span>
                </div>
                <div class="palette-actions"><button class="btn btn-primary" type="submit">Guardar paleta</button><small class="text-muted">La vista previa solo se conserva después de guardar.</small></div>
              </form>
              <form method="post" action="actions/company_brand.php" class="palette-restore-form">
                <?= csrf_field() ?><input type="hidden" name="action" value="restore_stepsup">
                <button class="btn btn-ghost" type="submit"><i data-lucide="rotate-ccw"></i> Restaurar colores StepsUP</button>
                <small class="text-muted">Azul marino, terracota y fondo claro para esta empresa.</small>
              </form>
            </div>
          </section>
          <?php endif; ?>

          <section class="settings-section" id="departamentos">
            <h2>Departamentos</h2>
            <p class="text-muted">Administra la estructura organizacional</p>
            <div class="card settings-card">
              <div class="dept-list">
                <?php if (!$departments): ?>
                  <p class="text-muted">No hay departamentos registrados.</p>
                <?php endif; ?>
                <?php foreach ($departments as $dept): ?>
                  <div class="dept-item">
                    <div class="dept-info"><strong<?= pm_department_attrs($dept['name'] ?? null) ?>><?= e($dept['name']) ?></strong><small><?= (int)$dept['employee_count'] ?> empleados</small></div>
                  </div>
                <?php endforeach; ?>
</div>
            </div>
          </section>
          <?php endif; ?>

          <?php if ($cfgAdmin): ?>

          <section class="settings-section" id="metodologia">
            <h2>Metodología de puntaje</h2>
            <p class="text-muted">Define cuánto pesa cada tipo de ítem (tareas, objetivos, entregables). El sistema calcula el puntaje de cada empleado según su avance, y este resultado alimenta sus evaluaciones y tus reportes.</p>

            <div class="card settings-card" style="margin-bottom:16px">
              <h3>Comportamientos por período</h3>
              <p class="text-muted">Define cuántas conductas observables debe acordar cada empleado antes de calificar su evaluación. La calificación final sigue siendo de 0 a 100.</p>
              <form method="post" action="actions/performance-policy.php">
                <?= csrf_field() ?>
                <div class="form-group"><label for="behavior-target">Cantidad requerida</label><input id="behavior-target" class="form-input" type="number" name="behavior_target" min="1" max="10" step="1" value="<?= performance_behavior_target($companyId) ?>" required></div>
                <div class="form-group"><label for="checkin-days">Frecuencia de seguimientos (días)</label><input id="checkin-days" class="form-input" type="number" name="checkin_days" min="14" max="180" step="1" value="<?= performance_checkin_interval_days($companyId) ?>" required><small class="text-muted">La vista de Seguimientos señalará cuándo corresponde una nueva conversación.</small></div>
                <button type="submit" class="btn btn-primary btn-small">Guardar reglas</button>
              </form>
            </div>

            <div class="card settings-card">
              <?php $ppKeep = task_punctuality_policy($companyId); ?>
              <form method="post" action="actions/scoring.php">
              <?= csrf_field() ?>
                <input type="hidden" name="punctuality_policy" value="<?= e($ppKeep['policy']) ?>">
                <input type="hidden" name="punctuality_grace_days" value="<?= (int)$ppKeep['grace_days'] ?>">
                <input type="hidden" name="punctuality_step_points" value="<?= (float)$ppKeep['step_points'] ?>">
                <input type="hidden" name="punctuality_min" value="<?= (float)$ppKeep['min'] ?>">
                <div class="form-group">
                  <label>Puntaje máximo del período</label>
                  <input type="number" name="max_score" class="form-input" min="1" max="1000" value="<?= (int)$scoring['max_score'] ?>">
                  <small class="text-muted">Total de puntos que puede alcanzar un empleado en el período.</small>
                </div>
                <div class="form-row">
                  <div class="form-group">
                    <label>Tareas (%)</label>
                    <input type="number" name="weight_tasks" class="form-input" min="0" max="100" step="0.5" value="<?= (float)$scoring['weight_tasks'] ?>">
                  </div>
                  <div class="form-group">
                    <label>Objetivos (%)</label>
                    <input type="number" name="weight_objectives" class="form-input" min="0" max="100" step="0.5" value="<?= (float)$scoring['weight_objectives'] ?>">
                  </div>
                  <div class="form-group">
                    <label>Entregables (%)</label>
                    <input type="number" name="weight_deliverables" class="form-input" min="0" max="100" step="0.5" value="<?= (float)$scoring['weight_deliverables'] ?>">
                  </div>
                </div>
                <div class="form-group">
                  <label>Peso del cumplimiento de asignaciones en la evaluación (%)</label>
                  <input type="number" name="weight_assignments" class="form-input" min="0" max="100" step="1" value="<?= (float)($scoring['weight_assignments'] ?? 60) ?>">
                  <small class="text-muted">Qué porcentaje de la nota de evaluación lo determina automáticamente el cumplimiento de tareas, objetivos y entregables. El resto lo define la valoración del evaluador.</small>
                </div>
                <div class="form-group">
                  <label style="display:flex;align-items:center;gap:8px;color:#334155">
                    <input type="checkbox" name="enabled" value="1" <?= (int)$scoring['enabled'] ? 'checked' : '' ?>> Habilitar cálculo automático de puntaje
                  </label>
                </div>
                <?php $sumPct = (float)$scoring['weight_tasks'] + (float)$scoring['weight_objectives'] + (float)$scoring['weight_deliverables']; ?>
                <p class="text-muted" style="font-size:13px">Tus pesos suman <strong data-scoring-sum><?= number_format($sumPct, 1) ?>%</strong>. Si suman más o menos de 100%, el sistema los normaliza proporcionalmente sobre el puntaje máximo.</p>
                <div class="form-actions">
                  <button class="btn btn-primary btn-small" type="submit">Guardar metodología</button>
                </div>
              </form>
            </div>

            <?php $pp = $ppKeep; ?>
            <div class="card settings-card" style="margin-top:16px">
              <h3 style="margin-top:0">Puntualidad en la evaluación de tareas</h3>
              <p class="text-muted" style="font-size:13px">
                La rúbrica de evaluación pondera Cumplimiento 35 %, Calidad 30 %, Puntualidad 20 % y Evidencia 15 %.
                Si la puntualidad no aplica (sin fecha límite válida, o con la política sin penalización),
                su peso se redistribuye proporcionalmente entre los demás criterios y queda explicado en el desglose.
                No se aplican descuentos automáticos que no hayas configurado aquí.
              </p>
              <form method="post" action="actions/scoring.php">
                <?= csrf_field() ?>
                <input type="hidden" name="max_score" value="<?= (int)$scoring['max_score'] ?>">
                <input type="hidden" name="weight_tasks" value="<?= (float)$scoring['weight_tasks'] ?>">
                <input type="hidden" name="weight_objectives" value="<?= (float)$scoring['weight_objectives'] ?>">
                <input type="hidden" name="weight_deliverables" value="<?= (float)$scoring['weight_deliverables'] ?>">
                <input type="hidden" name="weight_assignments" value="<?= (float)($scoring['weight_assignments'] ?? 60) ?>">
                <input type="hidden" name="enabled" value="<?= (int)$scoring['enabled'] ?>">
                <div class="form-group">
                  <label>Política</label>
                  <select name="punctuality_policy" class="form-select">
                    <option value="sin_penalizacion" <?= $pp['policy'] === 'sin_penalizacion' ? 'selected' : '' ?>>Sin penalización automática (peso redistribuido)</option>
                    <option value="binaria" <?= $pp['policy'] === 'binaria' ? 'selected' : '' ?>>Binaria: a tiempo 100, con demora 0</option>
                    <option value="proporcional" <?= $pp['policy'] === 'proporcional' ? 'selected' : '' ?>>Proporcional: descuento por día de demora</option>
                  </select>
                  <small class="text-muted">Activa una regla solo si tu organización la tiene acordada explícitamente.</small>
                </div>
                <div class="form-row">
                  <div class="form-group">
                    <label>Días de tolerancia</label>
                    <input type="number" name="punctuality_grace_days" class="form-input" min="0" max="30" step="1" value="<?= (int)$pp['grace_days'] ?>">
                    <small class="text-muted">Días que no cuentan como demora.</small>
                  </div>
                  <div class="form-group">
                    <label>Puntos por día tarde</label>
                    <input type="number" name="punctuality_step_points" class="form-input" min="0" max="100" step="0.5" value="<?= (float)$pp['step_points'] ?>">
                    <small class="text-muted">Solo aplica en la política proporcional.</small>
                  </div>
                  <div class="form-group">
                    <label>Puntaje mínimo</label>
                    <input type="number" name="punctuality_min" class="form-input" min="0" max="100" step="1" value="<?= (float)$pp['min'] ?>">
                    <small class="text-muted">Piso de la nota de puntualidad.</small>
                  </div>
                </div>
                <div class="form-actions">
                  <button class="btn btn-primary btn-small" type="submit">Guardar política de puntualidad</button>
                </div>
              </form>
            </div>

            <div class="card settings-card rubric-card">
              <div class="rubric-heading">
                <div><span class="rubric-eyebrow">ASÍ SE CALIFICA CADA ENTREGA</span>
                <h3>Rúbrica de evaluación de tareas</h3>
                <p class="text-muted">Consulta el peso de cada criterio y cómo se calcula la nota.</p></div>
                <span class="rubric-total">100 %<small>Peso total</small></span>
              </div>
              <?php
                $rubricWeights = task_eval_weights($pp['policy'] === 'sin_penalizacion' ? ['compliance', 'quality', 'evidence'] : null);
                $policyDescription = $pp['policy'] === 'sin_penalizacion'
                  ? 'Sin penalización: la puntualidad no se califica y su peso se reparte entre los otros criterios.'
                  : ($pp['policy'] === 'binaria'
                    ? 'Binaria: 100 puntos dentro del plazo y la tolerancia; 0 puntos al superarlos. Tolerancia: ' . $pp['grace_days'] . ' días.'
                    : 'Proporcional: desde 100 puntos se descuentan ' . $pp['step_points'] . ' puntos por día de demora, después de ' . $pp['grace_days'] . ' días de tolerancia. Mínimo: ' . $pp['min'] . ' puntos.');
              ?>
              <div class="rubric-policy"><strong>Política de puntualidad</strong>
                <p data-policy-summary aria-live="polite"><?= e($policyDescription) ?></p>
              </div>
              <p class="rubric-preview" data-policy-preview hidden>Vista previa sin guardar. Pulsa «Guardar política de puntualidad» para aplicar los cambios.</p>
              <div class="rubric-grid">
                  <?php foreach (deliverable_review_criteria() as $ck => $cc): ?>
                    <article class="rubric-criterion">
                      <div class="rubric-criterion-heading"><h4><?= e($cc['label']) ?></h4>
                        <span class="rubric-weight" data-rubric-weight="<?= e($ck) ?>" data-base-weight="<?= (float)$cc['weight'] ?>"><?= number_format($rubricWeights[$ck] ?? 0, 2, ',', '.') ?> %</span>
                      </div>
                      <p><?= e($cc['hint']) ?></p>
                      <span class="rubric-method" <?= !empty($cc['computed']) ? 'data-punctuality-method' : '' ?>><?= !empty($cc['computed']) ? ($pp['policy'] === 'sin_penalizacion' ? 'No aplica (peso redistribuido)' : 'Automática (según plazo y política)') : 'Nivel elegido por el revisor' ?></span>
                    </article>
                  <?php endforeach; ?>
              </div>
              <div class="rubric-levels"><h4>Niveles de calificación</h4>
                <div class="rubric-level-list"><?php foreach (task_eval_levels() as $lk => $lv): ?>
                  <span class="rubric-level"><strong><?= (int)$lv['score'] ?></strong><?= e($lv['label']) ?></span>
                <?php endforeach; ?></div>
                <p class="text-muted">Por debajo de Satisfactorio, el revisor debe justificar la nota.</p>
              </div>
              <details class="rubric-notes"><summary>Cómo se aplican estos pesos</summary>
                <p>Sin fecha límite válida, la puntualidad no aplica y su peso se reparte entre los otros criterios. Los pesos generales de tareas, objetivos y entregables se configuran por separado arriba.</p>
                <p>Cada revisión conserva su metodología: los cambios no alteran las notas ya registradas.</p>
              </details>
            </div>
          </section>
          <?php endif; ?>
        </div>
      </div>

<?php require_once __DIR__ . '/partials/footer.php'; ?>

