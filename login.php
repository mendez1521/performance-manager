<?php
/**
 * Inicio de sesión.
 */
require_once __DIR__ . '/includes/boot.php';

// Si ya hay sesión, redirigir
if (!empty($_SESSION['user_id'])) {
    $u = current_user();
    redirect(($u && (int)$u['is_super_admin'] === 1) ? 'saas-admin.php' : 'dashboard.php');
}

$page_title = 'Iniciar sesión';
require_once __DIR__ . '/partials/head.php';
?>
<div class="auth-page">
  <div class="auth-blob b1"></div>
  <div class="auth-blob b2"></div>
  <div class="auth-blob b3"></div>

  <div class="auth-grid">
    <!-- Panel visual -->
    <div class="auth-hero">
      <div class="auth-hero-top">
        <a class="auth-stepup-brand" href="index.php" aria-label="StepsUP Consulting LTD, ir al inicio">
          <img src="assets/img/stepsup-consulting.png" alt="StepsUP Consulting LTD" width="814" height="310">
        </a>
        <span class="auth-product-name">Performance Manager</span>
      </div>
      <div class="auth-hero-body">
        <h1>Impulsa el desempeño de tu <em>equipo</em></h1>
        <p>Objetivos, tareas, evaluaciones y competencias en un solo lugar para llevar tu organización al siguiente nivel.</p>
        <div class="auth-features">
          <div class="auth-feature">
            <span class="auth-f-icon"><i data-lucide="target"></i></span>
            Objetivos claros y medibles
          </div>
          <div class="auth-feature">
            <span class="auth-f-icon"><i data-lucide="check-circle-2"></i></span>
            Evaluaciones de desempeño continuas
          </div>
          <div class="auth-feature">
            <span class="auth-f-icon"><i data-lucide="bar-chart-3"></i></span>
            Reportes y métricas en tiempo real
          </div>
        </div>
<div class="auth-hero-quote">
          "Gestionar el talento nunca fue tan sencillo. Nuestro equipo creció un 24% en productividad en el primer trimestre."
          <small>— Bertrand De Windt, CFO</small>
        </div>
      </div>
    </div>

    <!-- Panel del formulario -->
    <div class="auth-form-wrap">
      <div class="auth-form-head">
        <div class="eyebrow"><span class="pulse"></span> BIENVENIDO DE VUELTA</div>
        <h2>Iniciar sesión</h2>
        <p>Accede a tu panel de gestión del desempeño.</p>
      </div>

      <?php if ($e = flash('error')): ?>
        <div class="auth-flash auth-flash-error"><i data-lucide="alert-circle"></i> <?= e($e) ?></div>
      <?php endif; ?>
      <?php if ($s = flash('success')): ?>
        <div class="auth-flash auth-flash-success"><i data-lucide="check-circle-2"></i> <?= e($s) ?></div>
      <?php endif; ?>

      <form method="post" action="actions/login.php" id="loginForm" novalidate>
        <?= csrf_field() ?>
        <div class="auth-field">
          <label for="email">Correo electrónico</label>
          <div class="auth-input-wrap">
            <input type="email" name="email" id="email" class="auth-input" placeholder="tucorreo@empresa.com" autocomplete="email" required>
            <span class="auth-input-icon"><i data-lucide="mail"></i></span>
          </div>
        </div>
        <div class="auth-field">
          <label for="password">Contraseña</label>
          <div class="auth-input-wrap">
            <input type="password" name="password" id="password" class="auth-input" placeholder="••••••••" autocomplete="current-password" required>
            <span class="auth-input-icon"><i data-lucide="lock"></i></span>
            <button type="button" class="auth-toggle-pass" id="togglePass" aria-label="Mostrar/ocultar contraseña"><i data-lucide="eye"></i></button>
          </div>
        </div>
        <div class="auth-options">
          <a href="forgot-password.php" class="link-sm" style="font-size:13px">¿Olvidaste tu contraseña?</a>
        </div>
        <button type="submit" class="btn btn-primary auth-btn">
          <i data-lucide="log-in"></i> Iniciar sesión
        </button>
      </form>

      <p style="text-align:center;color:#64748b;font-size:13px;margin-top:20px">
        ¿No tienes cuenta? <a href="register.php" class="link-sm">Solicita información</a>
      </p>
      <a href="index.php" class="auth-back"><i data-lucide="arrow-left"></i> Volver al inicio</a>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/partials/footer_public.php'; ?>

