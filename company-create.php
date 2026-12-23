<?php
require_once __DIR__ . '/includes/boot.php';
require_super_admin();
$requestId = (int)($_GET['request_id'] ?? 0);
$request = $requestId ? Database::row('SELECT * FROM company_requests WHERE id = ?', [$requestId]) : null;
if ($requestId && (!$request || $request['status'] === 'converted')) {
    set_flash('error', 'La solicitud no está disponible para crear una empresa.');
    redirect('saas-admin.php');
}
$old = $_SESSION['company_form_old'] ?? [];
unset($_SESSION['company_form_old']);
$countries = json_decode(file_get_contents(__DIR__ . '/assets/countries.json'), true);
$sectorCatalog = json_decode(file_get_contents(__DIR__ . '/config/country-sectors.json'), true);
$selectedCountry = (string)($old['country'] ?? $request['country'] ?? '');
$selectedSector = (string)($old['sector'] ?? $request['sector'] ?? '');
$active_page = 'company_create';
$page_title = 'Crear empresa';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
<div class="company-create-page"><div class="page-header"><div><h1>Crear empresa</h1><p class="page-subtitle">Configura la empresa, su administrador y las condiciones de acceso.</p></div><a class="btn btn-ghost" href="saas-admin.php">Panel del proveedor</a></div>
<?php if ($error = flash('error')): ?><p role="alert" class="company-form-error"><?= e($error) ?></p><?php endif; ?>
<?php if ($request): ?><p class="company-form-notice">Solicitud #<?= (int)$request['id'] ?> · <?= e($request['company_name']) ?></p><?php endif; ?>
<p class="company-create-intro">Completa los tres bloques. Los campos con * son obligatorios.</p><div class="company-create-layout"><div>
          <form method="post" action="actions/saas.php" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $request ? 'convert_request' : 'create_company' ?>">
            <input type="hidden" name="request_id" value="<?= (int)($request['id'] ?? 0) ?>">
            <input type="hidden" name="company_form" value="1">
            <section class="company-form-section" aria-labelledby="company-section-1"><h2 id="company-section-1"><span class="company-section-number" aria-hidden="true">01</span>Datos de la empresa</h2><div class="form-row">
              <div class="form-group">
                <label for="company-name">Nombre de la empresa *</label>
                <input id="company-name" type="text" name="name" value="<?= e($old['name'] ?? $request['company_name'] ?? '') ?>" class="form-input" required placeholder="Comercializadora del Norte">
              </div>
              <div class="form-group company-country-picker" data-sector-catalog="<?= e(json_encode($sectorCatalog, JSON_UNESCAPED_UNICODE)) ?>">
                <label for="company-country">País</label>
                <select id="company-country" name="country" class="form-input company-country-select">
                  <option value="">Selecciona un país</option>
                  <?php if ($selectedCountry !== '' && !in_array($selectedCountry, array_column($countries, 'name'), true)): ?>
                    <option value="<?= e($selectedCountry) ?>" selected><?= e($selectedCountry) ?> (dato existente)</option>
                  <?php endif; ?>
                  <?php foreach ($countries as $country): ?>
                    <option data-code="<?= e($country['code']) ?>" value="<?= e($country['name']) ?>" <?= $selectedCountry === $country['name'] ? 'selected' : '' ?>><?= e($country['name']) ?></option>
                  <?php endforeach; ?>
                </select>
                <details class="company-map-panel" open>
                  <summary>Elegir en el mapa</summary>
                  <div class="company-map-tools" aria-label="Controles del mapa">
                    <button type="button" data-map-command="in" aria-label="Acercar mapa">+</button>
                    <button type="button" data-map-command="out" aria-label="Alejar mapa">−</button>
                    <button type="button" data-map-command="left" aria-label="Mover mapa a la izquierda">←</button>
                    <button type="button" data-map-command="right" aria-label="Mover mapa a la derecha">→</button>
                    <button type="button" data-map-command="up" aria-label="Mover mapa hacia arriba">↑</button>
                    <button type="button" data-map-command="down" aria-label="Mover mapa hacia abajo">↓</button>
                    <button type="button" data-map-command="reset">Restablecer</button>
                  </div>
                  <div class="company-map-canvas"><?php readfile(__DIR__ . '/partials/country-map.svg'); ?></div>
                  <p class="company-map-status" aria-live="polite">Selecciona un país en el mapa o en la lista.</p>
                  <small>Cartografía: Natural Earth · Sectores sugeridos, no exhaustivos.</small>
                </details>
              </div>
              <div class="form-group">
                <label for="company-sector-choice">Sector económico</label>
                <select id="company-sector-choice" class="form-input company-sector-choice" disabled aria-describedby="company-sector-help"><option>Selecciona primero un país</option></select>
                <small id="company-sector-help">Las sugerencias se actualizan al cambiar de país.</small>
                <label for="company-sector" id="company-sector-custom-label" class="company-sector-custom-label">Sector de la empresa</label>
                <input id="company-sector" type="text" name="sector" value="<?= e($selectedSector) ?>" class="form-input" placeholder="Escribe el sector" maxlength="100">
              </div>
              <div class="form-group">
                <label for="company-phone">Teléfono</label>
                <input id="company-phone" type="text" name="phone" value="<?= e($old['phone'] ?? $request['phone'] ?? '') ?>" class="form-input" placeholder="+52 00 0000 0000">
              </div>
              <div class="form-group">
                <label for="company-logo">Logo de la empresa</label>
                <input id="company-logo" type="file" name="company_logo" accept="image/jpeg,image/png,image/webp" class="form-input" aria-describedby="company-logo-help">
                <small id="company-logo-help">Opcional. JPG, PNG o WebP, hasta 2 MB. También podrás cambiarlo después en Empresa.</small>
              </div>
              </div></section><section class="company-form-section" aria-labelledby="company-section-2"><h2 id="company-section-2"><span class="company-section-number" aria-hidden="true">02</span>Administrador principal <span style="margin-left:auto;font-size:11px;font-weight:700;color:var(--muted)">Primera cuenta de la empresa</span></h2><div class="form-row">
              <div class="form-group">
                <label for="company-admin_name">Nombre del administrador *</label>
                <input id="company-admin_name" type="text" name="admin_name" value="<?= e($old['admin_name'] ?? $request['contact_name'] ?? '') ?>" class="form-input" required>
              </div>
              <div class="form-group">
                <label for="company-admin_email">Usuario de acceso del administrador *</label>
                <input id="company-admin_email" type="email" name="admin_email" value="<?= e($old['admin_email'] ?? '') ?>" class="form-input" required placeholder="admin@empresa.pm.local" aria-describedby="company-admin-email-help">
                <small id="company-admin-email-help">Se propone <strong>admin@nombreempresa.pm.local</strong> al escribir la empresa. Es la primera cuenta administradora del sistema; puedes cambiar el usuario sugerido.</small>
              </div>
              <div class="form-group">
                <label for="company-password">Contraseña inicial *</label>
                <input id="company-password" type="password" autocomplete="new-password" name="password" class="form-input" required minlength="8" >
                <small class="text-muted">Mínimo 8 caracteres. Entrégasela al cliente.</small>
              </div>
              </div></section><section class="company-form-section" aria-labelledby="company-section-3"><h2 id="company-section-3"><span class="company-section-number" aria-hidden="true">03</span>Tipo de cuenta y acceso</h2><div class="form-row">
              <div class="company-access-explain"><strong>¿Qué sucede al crearla?</strong><p>Elige si esta empresa será una cuenta real o una demostración. La tarifa se acuerda por separado; no se cobra desde este formulario.</p></div>
              <div class="company-access-choice"><span class="company-access-choice-icon" aria-hidden="true"><i data-lucide="building-2"></i></span><div><strong>Empresa normal</strong><p>Se crea con acceso pendiente. Cuando acuerdes las condiciones, actívala desde el panel del proveedor. Después podrás suspender o reactivar el acceso.</p></div><span class="company-access-default">Predeterminado</span></div>
              <label class="company-demo-option" for="is_demo_alta"><input type="checkbox" name="is_demo" value="1" id="is_demo_alta" <?= !empty($old['is_demo']) ? 'checked' : '' ?>><span><strong>Crear como cuenta demo</strong><small>Se activa de inmediato para hacer pruebas. Sus usuarios siguen necesitando correo y contraseña para entrar; no es un acceso público.</small></span></label>
            </div>
            </section><div class="form-actions"><a href="saas-admin.php" class="btn btn-ghost">Volver al panel</a>
              <button type="submit" class="btn btn-primary"><i data-lucide="check"></i> Crear empresa</button>
            </div>
          </form>
</div></div>
</div>
<script><?php readfile(__DIR__ . '/js/company-country.js'); ?></script>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
