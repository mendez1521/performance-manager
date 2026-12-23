<?php
/**
 * Restablecimiento de contraseña. Recibe ?token= y permite fijar una nueva.
 */
require_once __DIR__ . '/includes/boot.php';

$token = trim($_GET['token'] ?? '');

// Validar el token antes de mostrar el formulario
$reset = null;
if ($token !== '') {
    $reset = Database::row(
        'SELECT * FROM password_resets
         WHERE token = ? AND used_at IS NULL AND expires_at > NOW()',
        [$token]
    );
}

$page_title = 'Restablecer contraseña';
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
      <h1 style="font-size:26px;letter-spacing:-1px;margin-bottom:10px">Nueva contraseña</h1>

      <?php if (!$reset): ?>
        <p style="color:#64748b;font-size:14px;margin-bottom:18px">El enlace es inválido o ha expirado. Solicita un nuevo enlace de recuperación.</p>
        <a href="forgot-password.php" class="btn btn-primary btn-large" style="width:100%;text-align:center">Solicitar nuevo enlace</a>
      <?php else: ?>
        <p style="color:#64748b;font-size:14px;margin-bottom:22px">Elige una nueva contraseña para <strong><?= e($reset['email']) ?></strong>.</p>

        <?php if ($err = flash('error')): ?>
          <div class="alert alert-danger" style="margin-bottom:18px"><?= e($err) ?></div>
        <?php endif; ?>

        <form action="actions/reset-password.php" method="post" id="resetForm">
          <?= csrf_field() ?>
          <input type="hidden" name="token" value="<?= e($token) ?>">
          <div class="form-group">
            <label for="password">Nueva contraseña</label>
            <input type="password" id="password" name="password" class="form-input" placeholder="Mínimo 8 caracteres" minlength="8" required>
          </div>
          <div class="form-group">
            <label for="password_confirmation">Confirmar contraseña</label>
            <input type="password" id="password_confirmation" name="password_confirmation" class="form-input" placeholder="Repite la contraseña" required>
          </div>
          <button type="submit" class="btn btn-primary btn-large" style="width:100%">Guardar nueva contraseña</button>
        </form>
      <?php endif; ?>

      <p style="text-align:center;color:#64748b;font-size:14px;margin-top:18px">
        <a href="login.php" style="color:var(--primary);font-weight:800">← Volver a iniciar sesión</a>
      </p>
    </div>
  </main>

<?php require_once __DIR__ . '/partials/footer_public.php'; ?>

