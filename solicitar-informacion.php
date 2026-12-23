<?php
/**
 * Pagina publica "Solicitar informacion".
 *
 * No requiere sesion: la empresa no se registra sola. Solo deja sus datos de
 * contacto en `company_requests` y el proveedor revisa la solicitud, conoce
 * sus necesidades, muestra la plataforma, acuerda el alcance y el precio y, por
 * ultimo, entrega el acceso de administrador.
 *
 * No se anuncian precios, plazos de respuesta ni condiciones comerciales: el
 * acuerdo se define caso por caso.
 */
require_once __DIR__ . '/includes/boot.php';

onboarding_ensure_schema();

$contactEmail = trim((string)(get_setting('contact_email') ?: ''));
$contactPhone = trim((string)(get_setting('contact_phone') ?: ''));
$contactTel   = preg_replace('/[^0-9+\-]/', '', $contactPhone);

// Las opciones del formulario viven en functions.php para que esta pagina y el
// handler que valida lo recibido nunca se desincronicen.
$interests       = request_interest_options();
// Conservamos las solicitudes históricas; las nuevas se orientan al alta real.
unset($interests['demostracion']);
$employeeRanges  = request_employee_range_options();
$countries       = request_country_options();
$countryEntries  = json_decode((string)file_get_contents(__DIR__ . '/assets/countries.json'), true) ?: [];
$countryCodes    = array_column($countryEntries, 'code', 'name');
$sectorCatalog   = json_decode((string)file_get_contents(__DIR__ . '/config/country-sectors.json'), true) ?: ['default' => [], 'countries' => []];

// Valores escritos por el visitante: se conservan si el envio falla. El valor
// de la URL (?interes=demo) solo sirve como preseleccion cuando no hay envio previo.
$old = flash('request_values', []);
$old = is_array($old) ? $old : [];

$queryInterest   = (string)($_GET['interes'] ?? '');
$queryMap        = [
    'demo'          => 'informacion',
    'informacion'   => 'informacion',
    'demostracion'  => 'informacion',
    'propuesta'     => 'propuesta',
];
$presetInterest  = array_key_exists($queryInterest, $queryMap) ? $queryMap[$queryInterest] : '';

$form = array_merge([
    'company_name'       => '',
    'contact_name'       => '',
    'email'              => '',
    'phone'              => '',
    'country'            => '',
    'sector'             => '',
    'employees_estimate' => '',
    'interest'           => $presetInterest,
    'message'            => '',
], $old);
if ($form['interest'] === 'demostracion') $form['interest'] = 'informacion';

$page_title = 'Solicitar información';
$body_class = '';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/navbar.php';
?>
  <main>
    <!-- Avisos de resultado: arriba del todo para que se lean sin desplazar -->
    <?php if ($f = flash('success')): ?>
      <div class="si-flash jp-note jp-note-success" role="status"><?= icon('check') ?><div><?= e($f) ?></div></div>
    <?php endif; ?>
    <?php if ($err = flash('error')): ?>
      <div class="si-flash jp-note jp-note-error" role="alert"><?= icon('x') ?><div><?= e($err) ?></div></div>
    <?php endif; ?>

    <!-- Encabezado -->
    <section class="section" style="padding-top:64px;padding-bottom:20px">
      <div class="section-heading">
        <div class="eyebrow">SOLICITAR INFORMACIÓN</div>
        <h1 class="si-title">Conoce Performance Manager para tu equipo.</h1>
        <p>
          Cuéntanos cómo trabaja hoy tu organización y qué necesitas medir. Revisamos tu
          solicitud, te mostramos la plataforma en acción y acordamos contigo el alcance
          y el precio según el tamaño de tu equipo.
        </p>
      </div>
    </section>

    <!-- Qué incluye la plataforma -->
    <section class="section" style="padding-top:10px">
      <div class="section-heading">
        <div class="eyebrow">QUÉ RESUELVE</div>
        <h2>Todo el ciclo de desempeño en un solo lugar.</h2>
        <p>
          La empresa no se registra sola: primero conocemos tus necesidades y después
          te entregamos el acceso de administrador de tu espacio.
        </p>
      </div>

      <div class="feature-grid">
        <article class="feature-card">
          <span class="feature-icon"><?= icon('objectives') ?></span>
          <h3>Objetivos</h3>
          <p>Define objetivos por área y por persona, con pesas y periodicidad para que cada quien sepa qué se espera de su trabajo.</p>
        </article>
        <article class="feature-card">
          <span class="feature-icon"><?= icon('deliverables') ?></span>
          <h3>Entregables</h3>
          <p>Presenta los resultados del trabajo con archivos de evidencia. Revisa cada entrega, apruébala o devuélvela con observaciones para corregir.</p>
        </article>
        <article class="feature-card">
          <span class="feature-icon"><?= icon('tasks') ?></span>
          <h3>Tareas</h3>
          <p>Organiza las actividades del equipo, asigna responsables y define prioridades y fechas límite para dar seguimiento al avance.</p>
        </article>
        <article class="feature-card">
          <span class="feature-icon"><?= icon('evaluations') ?></span>
          <h3>Evaluaciones</h3>
          <p>Evaluaciones por rúbrica y 360°, con historial de revisiones para ver la evolución de cada colaborador.</p>
        </article>
        <article class="feature-card">
          <span class="feature-icon"><?= icon('competencies') ?></span>
          <h3>Competencias</h3>
          <p>Catálogo de competencias por puesto y nivel, para evaluar el perfil además del cumplimiento de tareas.</p>
        </article>
        <article class="feature-card">
          <span class="feature-icon"><?= icon('organization') ?></span>
          <h3>Estructura del equipo</h3>
          <p>Departamentos, puestos, empleados y la jerarquía de responsables, con datos aislados por empresa.</p>
        </article>
        <article class="feature-card">
          <span class="feature-icon"><?= icon('reports') ?></span>
          <h3>Reportes</h3>
          <p>Indicadores de desempeño por equipo y por persona para tomar decisiones con información, no con percepciones.</p>
        </article>
      </div>
    </section>

    <!-- Cómo trabajamos -->
    <section class="section workflow">
      <div class="section-heading">
        <div class="eyebrow">CÓMO TRABAJAMOS</div>
        <h2>Del contacto al acceso, paso a paso.</h2>
        <p>El precio se prepara según tus necesidades y el tamaño de tu equipo. No hay planes cerrados ni cobros automáticos.</p>
      </div>
      <div class="steps">
        <div class="step">
          <span>01</span>
          <h3>Conocemos tus necesidades</h3>
          <p>Revisamos tu solicitud y conversamos sobre cómo mides hoy el desempeño y qué quieres resolver.</p>
        </div>
        <div class="step">
          <span>02</span>
          <h3>Te mostramos la plataforma</h3>
          <p>Revisamos contigo las funciones que necesita tu empresa para comenzar a trabajar.</p>
        </div>
        <div class="step">
          <span>03</span>
          <h3>Acordamos alcance y precio</h3>
          <p>Definimos juntos el alcance y el precio según el tamaño de tu equipo, sin costos ocultos.</p>
        </div>
        <div class="step">
          <span>04</span>
          <h3>Te damos el acceso</h3>
          <p>Creamos tu empresa y tu usuario administrador. Desde ahí tú repartes las cuentas de tus colaboradores.</p>
        </div>
        <div class="step">
          <span>05</span>
          <h3>Configuras y arrancas</h3>
          <p>Cargas tu estructura, defines objetivos y gestionas el ciclo de evaluaciones con tu equipo.</p>
        </div>
        <div class="step">
          <span>06</span>
          <h3>Mides y mejoras</h3>
          <p>Consultas reportes, detectas brechas y ajustas el plan de trabajo del siguiente periodo.</p>
        </div>
      </div>
    </section>

    <!-- Formulario -->
    <section class="section request-section" id="formulario" style="padding-top:70px">
      <div class="section-heading">
        <div class="eyebrow">SOLICITUD</div>
        <h2>Déjanos tus datos.</h2>
        <p>Necesitamos el nombre de tu empresa, tu nombre y un correo para poder contactarte.</p>
      </div>

      <div class="request-grid">
        <div class="request-info">
          <h3>Qué pasa después de enviar el formulario</h3>
          <ul class="request-list">
            <li>
              <span class="request-ic"><?= icon('check-check') ?></span>
              <div><b>Revisamos tu solicitud</b><p>La recibe el equipo del proveedor y se estudia para preparar el siguiente paso.</p></div>
            </li>
            <li>
              <span class="request-ic"><?= icon('conversations') ?></span>
              <div><b>Te contactamos</b><p>Conversamos sobre tu equipo, tus objetivos y qué te gustaría mejorar.</p></div>
            </li>
            <li>
              <span class="request-ic"><?= icon('evaluations') ?></span>
              <div><b>Acuerdo por teléfono</b><p>Definimos contigo el alcance del servicio y la tarifa para tu empresa.</p></div>
            </li>
            <li>
              <span class="request-ic"><?= icon('users_cog') ?></span>
              <div><b>Alta acompañada</b><p>Creamos tu empresa y tu usuario administrador; tú repartes las cuentas.</p></div>
            </li>
          </ul>

          <?php if ($contactEmail !== '' || ($contactPhone !== '' && $contactTel !== '')): ?>
            <div class="si-contact">
              <b>¿Prefieres hablar con alguien antes de enviar el formulario?</b>
              <p>
                <?php if ($contactEmail !== ''): ?>
                  <a href="mailto:<?= e($contactEmail) ?>"><?= icon('mail') ?> <?= e($contactEmail) ?></a>
                <?php endif; ?>
                <?php if ($contactEmail !== '' && $contactPhone !== '' && $contactTel !== ''): ?> · <?php endif; ?>
                <?php if ($contactPhone !== '' && $contactTel !== ''): ?>
                  <a href="tel:<?= e($contactTel) ?>"><?= icon('phone') ?> <?= e($contactPhone) ?></a>
                <?php endif; ?>
              </p>
            </div>
          <?php endif; ?>
        </div>

        <div class="card request-card">
          <h3>Solicita información</h3>
          <p class="request-card-sub">El alta no es automática: primero revisamos tu solicitud.</p>

          <?php if ($f = flash('success')): ?>
            <div class="jp-note jp-note-success"><?= icon('check') ?><div><?= e($f) ?></div></div>
          <?php endif; ?>
          <?php if ($err = flash('error')): ?>
            <div class="jp-note jp-note-error"><?= icon('x') ?><div><?= e($err) ?></div></div>
          <?php endif; ?>

          <?php // Los avisos se muestran arriba de la pagina: flash() borra al leer. ?>
          <form action="actions/register.php" method="post" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="origin" value="solicitar">

            <!-- Trampa para bots: invisible y nunca rellenada por una persona. -->
            <div class="hp-field" aria-hidden="true">
              <label for="sitio-web">No rellenes este campo</label>
              <input type="text" id="sitio-web" name="website" tabindex="-1" autocomplete="off">
            </div>

            <div class="form-group">
              <label for="r-empresa">Nombre de la empresa <span class="req">*</span></label>
              <input type="text" id="r-empresa" name="company_name" class="form-input" placeholder="Tu empresa"
                     required maxlength="120" value="<?= e($form['company_name']) ?>">
            </div>

            <div class="form-row">
              <div class="form-group">
                <label for="r-contacto">Nombre de contacto <span class="req">*</span></label>
                <input type="text" id="r-contacto" name="contact_name" class="form-input" placeholder="Nombre completo"
                       required maxlength="120" value="<?= e($form['contact_name']) ?>">
              </div>
              <div class="form-group">
                <label for="r-telefono">Teléfono</label>
                <input type="tel" id="r-telefono" name="phone" class="form-input" placeholder="+52 600 000 0000"
                       maxlength="30" value="<?= e($form['phone']) ?>">
              </div>
            </div>

            <div class="form-row">
              <div class="form-group">
                <label for="r-correo">Correo de trabajo <span class="req">*</span></label>
                <input type="email" id="r-correo" name="email" class="form-input" placeholder="contacto@tuempresa.com"
                       required maxlength="150" value="<?= e($form['email']) ?>">
              </div>
              <div class="form-group">
                <label for="r-interes">¿Qué te interesa? <span class="req">*</span></label>
                <select id="r-interes" name="interest" class="form-select" required>
                  <option value="">Selecciona una opción</option>
                  <?php foreach ($interests as $value => $label): ?>
                    <option value="<?= e($value) ?>"<?= $form['interest'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>

            <div class="form-row">
              <div class="form-group">
                <label for="r-empleados">Número de empleados</label>
                <select id="r-empleados" name="employees_estimate" class="form-select">
                  <option value="">No lo sé todavía</option>
                  <?php foreach ($employeeRanges as $value => $label): ?>
                    <option value="<?= (int)$value ?>"<?= (string)$form['employees_estimate'] === (string)$value ? ' selected' : '' ?>><?= e($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>

            <div class="request-location-fields">
              <div class="form-group company-country-picker" data-sector-catalog="<?= e(json_encode($sectorCatalog, JSON_UNESCAPED_UNICODE)) ?>">
                <label for="r-pais">País</label>
                <select id="r-pais" name="country" class="form-select company-country-select">
                  <option value="">Selecciona un país</option>
                  <?php foreach ($countries as $country): ?>
                    <option data-code="<?= e($countryCodes[$country] ?? '') ?>" value="<?= e($country) ?>"<?= $form['country'] === $country ? ' selected' : '' ?>><?= e($country) ?></option>
                  <?php endforeach; ?>
                </select>
                <details class="company-map-panel" open>
                  <summary>Elegir país en el mapa</summary>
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
                </details>
              </div>
              <div class="form-group">
                <label for="r-sector-choice">Sector económico</label>
                <select id="r-sector-choice" class="form-select company-sector-choice" disabled aria-describedby="r-sector-help"><option>Selecciona primero un país</option></select>
                <small id="r-sector-help" class="text-muted">Las opciones se actualizan según el país. También puedes escribir otro sector.</small>
                <label for="r-sector" class="company-sector-custom-label">Otro sector</label>
                <input type="text" id="r-sector" name="sector" class="form-input" placeholder="Escribe el sector"
                       maxlength="80" value="<?= e($form['sector']) ?>">
              </div>
            </div>

            <div class="form-group">
              <label for="r-mensaje">¿Qué necesitas?</label>
              <textarea id="r-mensaje" name="message" class="form-input" rows="4" maxlength="2000"
                        placeholder="Cuéntanos brevemente qué buscas evaluar y cuántos colaboradores tienes."><?= e($form['message']) ?></textarea>
            </div>

            <button type="submit" class="btn btn-primary btn-large" style="width:100%;margin-top:6px">Enviar solicitud</button>
            <p class="request-privacy"><?= icon('permissions') ?> Tus datos se usan únicamente para contactarte sobre esta solicitud.</p>
          </form>

          <p style="text-align:center;color:var(--muted);font-size:13px;margin:18px 0 0">
            ¿Ya tienes cuenta? <a href="login.php" style="color:var(--primary);font-weight:700">Inicia sesión</a>
          </p>
        </div>
      </div>
    </section>

    <!-- Preguntas frecuentes -->
    <section class="section faq" id="faq">
      <div class="section-heading">
        <div class="eyebrow">PREGUNTAS FRECUENTES</div>
        <h2>Lo esencial antes de escribirnos.</h2>
      </div>
      <div class="faq-list">
        <details>
          <summary>¿Necesito crear una cuenta para empezar?</summary>
          <p>No. La empresa no se registra sola. Envías el formulario, revisamos tu solicitud, te contactamos y, cuando acordamos el alcance, te entregamos el usuario administrador de tu empresa.</p>
        </details>
        <details>
          <summary>¿El precio está publicado en la web?</summary>
          <p>No. El alcance y el precio se preparan según las necesidades de tu organización y el tamaño de tu equipo. Los coordinamos contigo antes de empezar; no hay cobros automáticos ni planes cerrados.</p>
        </details>
        <details>
          <summary>¿Qué necesito para solicitar el acceso?</summary>
          <p>El nombre de tu empresa, una persona de contacto y un correo. También puedes indicar tu teléfono y cuántos colaboradores tiene tu equipo para que acordemos el servicio contigo.</p>
        </details>
        <details>
          <summary>¿Cada empresa tiene sus propios datos?</summary>
          <p>Sí. Cada organización tiene un espacio aislado: sus empleados, objetivos, evaluaciones y reportes son privados y no se comparten con otras empresas de la plataforma.</p>
        </details>
        <details>
          <summary>¿Necesito instalar algo?</summary>
          <p>No. Es una plataforma web: entras desde cualquier navegador, sin instalar programas ni mantener servidores.</p>
        </details>
        <details>
          <summary>¿Quién reparte las cuentas de mi equipo?</summary>
          <p>Tú. Al darte de alta recibes un usuario administrador con el que creas los puestos, das de alta a tus colaboradores y les asignas sus accesos.</p>
        </details>
        <details>
          <summary>¿Puedo cambiar lo que escribí en el formulario?</summary>
          <p>Si todavía no hemos convertido tu solicitud en una empresa, puedes volver a enviarla con los datos corregidos: se actualiza la misma solicitud en lugar de crear una duplicada.</p>
        </details>
      </div>
    </section>

    <!-- Cierre -->
    <section class="cta section">
      <div>
        <span class="eyebrow">EMPIEZA HOY</span>
        <h2>Haz que el desempeño de tu equipo sea medible.</h2>
        <p>Solicita información, conocemos tu equipo y te preparamos una propuesta a tu medida.</p>
      </div>
      <a class="btn btn-white btn-large" href="#formulario">Ir al formulario →</a>
    </section>
  </main>

<script><?php readfile(__DIR__ . '/js/company-country.js'); ?></script>

<?php require_once __DIR__ . '/partials/footer_landing.php'; ?>
