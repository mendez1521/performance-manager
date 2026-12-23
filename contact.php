<?php
require_once __DIR__ . '/includes/boot.php';

$contactEmail   = (string)(get_setting('contact_email') ?: '');
$contactPhone   = (string)(get_setting('contact_phone') ?: '');
$contactAddress = (string)(get_setting('contact_address') ?: '');

$page_title = 'Contáctanos';
$body_class = '';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/navbar.php';
?>
  <main>
    <section class="section">
      <div class="section-heading">
        <div class="eyebrow">HABLEMOS</div>
        <h2>Contáctanos</h2>
        <p>Cuéntanos tu proyecto y te ayudaremos a encontrar la mejor solución.</p>
      </div>

<div class="feature-grid" style="max-width:1050px;margin:auto">
        <article class="feature-card">
          <span class="feature-icon"><?= icon('mail') ?></span>
          <h3>Correo</h3>
          <?php if ($contactEmail): ?>
            <p><a href="mailto:<?= e($contactEmail) ?>"><?= e($contactEmail) ?></a></p>
          <?php else: ?>
            <p class="text-muted">—</p>
          <?php endif; ?>
        </article>
        <article class="feature-card">
          <span class="feature-icon"><?= icon('phone') ?></span>
          <h3>Teléfono</h3>
          <?php if ($contactPhone): ?>
            <p><a href="tel:<?= e($contactPhone) ?>"><?= e($contactPhone) ?></a></p>
          <?php else: ?>
            <p class="text-muted">—</p>
          <?php endif; ?>
        </article>
        <article class="feature-card">
          <span class="feature-icon"><?= icon('map-pin') ?></span>
          <h3>Dirección</h3>
          <?php if ($contactAddress): ?>
            <p><?= e($contactAddress) ?></p>
          <?php else: ?>
            <p class="text-muted">—</p>
          <?php endif; ?>
        </article>
      </div>
    </section>

    <section class="section" style="padding-top:20px">
      <?php if ($f = flash('success')): ?>
        <div class="alert alert-success" style="max-width:680px;margin:0 auto 18px"><?= e($f) ?></div>
      <?php endif; ?>
      <?php if ($err = flash('error')): ?>
        <div class="alert alert-danger" style="max-width:680px;margin:0 auto 18px"><?= e($err) ?></div>
      <?php endif; ?>

      <div class="card" style="max-width:680px;margin:auto">
        <h3 style="font-size:20px;margin-bottom:22px">Envíanos un mensaje</h3>
        <form action="actions/contact.php" method="post">
          <?= csrf_field() ?>
          <div class="form-row">
            <div class="form-group">
              <label for="nombre">Nombre</label>
              <input type="text" id="nombre" name="nombre" class="form-input" placeholder="Tu nombre" required>
            </div>
            <div class="form-group">
              <label for="correo">Correo electrónico</label>
              <input type="email" id="correo" name="correo" class="form-input" placeholder="correo@ejemplo.com" required>
            </div>
          </div>

          <div class="form-group">
            <label for="asunto">Asunto</label>
            <input type="text" id="asunto" name="asunto" class="form-input" placeholder="¿En qué podemos ayudarte?" required>
          </div>

          <div class="form-group">
            <label for="mensaje">Mensaje</label>
            <textarea id="mensaje" name="mensaje" class="form-input" rows="5" placeholder="Escribe tu mensaje aquí..." required></textarea>
          </div>

          <button type="submit" class="btn btn-primary btn-large" style="width:100%">Enviar mensaje</button>
        </form>
      </div>
    </section>
  </main>

<?php require_once __DIR__ . '/partials/footer_landing.php'; ?>

