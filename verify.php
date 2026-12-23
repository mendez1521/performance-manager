<?php
require_once __DIR__ . '/includes/boot.php';

$email = trim($_GET['email'] ?? ($_SESSION['pending_verify_email'] ?? ''));
$confirmedEmail = $email !== '' ? e($email) : 'tu correo electrónico';

$page_title = 'Verifica tu correo';
$body_class = '';
require_once __DIR__ . '/partials/head.php';
?>
  <main class="section" style="max-width:480px;margin:auto;display:flex;flex-direction:column;justify-content:center;min-height:100vh">
    <a class="brand" href="index.php" style="justify-content:center;margin-bottom:28px">
      <span class="brand-mark">P</span>
      <span>Performance<span>Manager</span></span>
    </a>

    <?php if ($f = flash('success')): ?>
      <div class="alert alert-success" style="margin-bottom:18px"><?= e($f) ?></div>
    <?php endif; ?>
    <?php if ($err = flash('error')): ?>
      <div class="alert alert-danger" style="margin-bottom:18px"><?= e($err) ?></div>
    <?php endif; ?>

    <div class="card" style="text-align:center;padding:40px 22px">
      <span class="feature-icon" style="margin:0 auto 18px"><i data-lucide="mail-check"></i></span>
      <div class="eyebrow" style="justify-content:center;margin-bottom:10px">VERIFICACIÓN</div>
      <h1 style="font-size:26px;letter-spacing:-1px;margin-bottom:12px">Verifica tu correo</h1>
      <p style="color:#64748b;font-size:15px;margin-bottom:26px">Te enviamos un enlace de verificación a <strong><?= $confirmedEmail ?></strong>. Revisa tu bandeja de entrada para activar tu cuenta.</p>

      <form method="post" action="actions/resend-verify.php">
        <?= csrf_field() ?>
        <input type="hidden" name="email" value="<?= e($email) ?>">
        <button class="btn btn-primary btn-large" style="width:100%" <?= $email === '' ? 'disabled' : '' ?>>Reenviar correo</button>
      </form>

      <p style="text-align:center;color:#64748b;font-size:14px;margin-top:18px">
        <a href="index.php" style="color:var(--primary);font-weight:800">← Volver al inicio</a>
      </p>
    </div>
  </main>

<?php require_once __DIR__ . '/partials/footer_public.php'; ?>

