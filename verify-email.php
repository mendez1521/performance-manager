<?php
require_once __DIR__ . '/includes/boot.php';

$token = trim($_GET['token'] ?? '');
$success = false;
$message = '';

if ($token !== '') {
    $row = Database::row(
        "SELECT ev.*, u.email FROM email_verifications ev JOIN users u ON u.id = ev.user_id
         WHERE ev.token = ? AND ev.used = 0 AND ev.expires_at > NOW()",
        [$token]
    );
    if ($row) {
        Database::execute("UPDATE users SET email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?", [(int)$row['user_id']]);
        Database::execute("UPDATE email_verifications SET used = 1 WHERE id = ?", [(int)$row['id']]);
        $success = true;
        $message = 'Tu correo ha sido verificado correctamente. Ya puedes iniciar sesión.';
    } else {
        $message = 'El enlace de verificación no es válido o ha expirado.';
    }
} else {
    $message = 'Falta el token de verificación.';
}

$page_title = 'Verificación de correo';
$body_class = '';
require_once __DIR__ . '/partials/head.php';
?>
  <main class="section" style="max-width:480px;margin:auto;display:flex;flex-direction:column;justify-content:center;min-height:100vh">
    <a class="brand" href="index.php" style="justify-content:center;margin-bottom:28px">
      <span class="brand-mark">P</span>
      <span>Performance<span>Manager</span></span>
    </a>
    <div class="card" style="text-align:center;padding:40px 22px">
      <span class="feature-icon" style="margin:0 auto 18px"><i data-lucide="<?= $success ? 'badge-check' : 'alert-triangle' ?>"></i></span>
      <div class="eyebrow" style="justify-content:center;margin-bottom:10px">VERIFICACIÓN DE CORREO</div>
      <h1 style="font-size:26px;letter-spacing:-1px;margin-bottom:12px"><?= $success ? '¡Correo verificado!' : 'Verificación fallida' ?></h1>
      <p style="color:#64748b;font-size:15px;margin-bottom:26px"><?= e($message) ?></p>
      <a class="btn btn-primary btn-large" style="width:100%;text-decoration:none" href="login.php">Iniciar sesión</a>
    </div>
  </main>
<?php require_once __DIR__ . '/partials/footer_public.php'; ?>

