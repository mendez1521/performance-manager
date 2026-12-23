<?php
require_once __DIR__ . '/includes/boot.php';

$page_title = 'Recuperar contraseña';
$body_class = '';
require_once __DIR__ . '/partials/head.php';
?>
  <main class="section" style="max-width:480px;margin:auto;display:flex;flex-direction:column;justify-content:center;min-height:100vh">
    <a class="brand" href="index.php" style="justify-content:center;margin-bottom:28px">
      <span class="brand-mark">P</span>
      <span>Performance<span>Manager</span></span>
    </a>

    <div class="card">
      <div class="eyebrow" style="margin-bottom:10px">CUENTA</div>
      <h1 style="font-size:26px;letter-spacing:-1px;margin-bottom:10px">Recuperar contraseña</h1>
      <p style="color:#64748b;font-size:14px;margin-bottom:22px">Si usas un correo externo, te enviaremos un enlace. Si tu usuario termina en <strong>.pm.local</strong>, solicita el cambio de contraseña al administrador de tu empresa o al proveedor.</p>

      <?php if ($f = flash('success')): ?>
        <div class="alert alert-success" style="margin-bottom:18px"><?= e($f) ?></div>
      <?php endif; ?>
      <?php if ($err = flash('error')): ?>
        <div class="alert alert-danger" style="margin-bottom:18px"><?= e($err) ?></div>
      <?php endif; ?>

      <form action="actions/forgot-password.php" method="post">
        <?= csrf_field() ?>
        <div class="form-group">
          <label for="email">Correo electrónico</label>
          <div style="position:relative">
            <i data-lucide="mail" style="position:absolute;left:14px;top:50%;transform:translateY(-50%);width:16px;height:16px;color:#94a3b8"></i>
            <input type="email" id="email" name="email" class="form-input" placeholder="correo@ejemplo.com" style="padding-left:40px" required>
          </div>
        </div>

        <button type="submit" class="btn btn-primary btn-large" style="width:100%">Enviar enlace de recuperación</button>
      </form>

      <p style="text-align:center;color:#64748b;font-size:14px;margin-top:18px">
        <a href="login.php" style="color:var(--primary);font-weight:800">← Volver a iniciar sesión</a>
      </p>
    </div>
  </main>

<?php require_once __DIR__ . '/partials/footer_public.php'; ?>

