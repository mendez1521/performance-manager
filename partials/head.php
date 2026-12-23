<?php
/**
 * Apertura común de página.
 * Variables opcionales: $page_title, $body_class
 */
$page_title = $page_title ?? APP_NAME;
require_once __DIR__ . '/../includes/branding.php';
$brandUser = $GLOBALS['current_user'] ?? null;
$introToken = '';
if ($brandUser) {
    $_SESSION['pm_intro_token'] ??= bin2hex(random_bytes(8));
    $introToken = $_SESSION['pm_intro_token'];
}
$body_class = trim(($body_class ?? '') . ($brandUser ? ' app-body' : ''));
$palette = $brandUser && current_company_id() > 0 ? company_palette(current_company_id()) : ['primary' => '#0a2f59', 'button' => '#b33b2d', 'accent' => '#b33b2d', 'panel' => '#ffffff'];
$brandColor = $palette['primary'];
$brandDark = brand_mix($brandColor, '#000000', .15);
$sidebarActiveInk = brand_mix($brandColor, '#000000', .55);
$brandSoft = brand_mix($brandColor, '#ffffff', .91);
$accentSoft = brand_mix($palette['accent'], '#ffffff', .92);
$brandOn = brand_on_color($brandColor);
$buttonDark = brand_mix($palette['button'], '#000000', .15);
$buttonOn = brand_on_color($palette['button']);
if (defined('AJAX_REQUEST') && AJAX_REQUEST) {
    // Navegación SPA: capturar todo el output en un buffer y, al final (footer.php),
    // extraer y devolver únicamente el contenido de <main class="app-content">.
    ob_start();
    return;
}
?><!DOCTYPE html>
<html lang="<?= e(app_locale()) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="google" content="notranslate">
  <?php if (!empty($page_base)): ?><base href="<?= e($page_base) ?>"><?php endif; ?>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="icon" type="image/png" href="favicon.png?v=3" sizes="128x128">
  <link rel="shortcut icon" href="favicon.ico?v=3">
  <title><?= e($page_title) ?> | <?= e(APP_NAME) ?></title>
  <script src="js/theme.js?v=<?= substr(file_exists(__DIR__ . '/../js/theme.js') ? md5_file(__DIR__ . '/../js/theme.js') : '1', 0, 12) ?>"></script>
  <?php $css_file = __DIR__ . '/../css/style.css'; $css_ver = file_exists($css_file) ? md5_file($css_file) : '1'; ?>
  <link rel="stylesheet" href="css/style.css?v=<?= substr($css_ver, 0, 12) ?>">
  <?php $tasks_layout_file = __DIR__ . '/../css/tasks-layout.css'; ?>
  <link rel="stylesheet" href="css/tasks-layout.css?v=<?= is_file($tasks_layout_file) ? substr(md5_file($tasks_layout_file), 0, 12) : '1' ?>">
  <?php $news_admin_file = __DIR__ . '/../css/news-admin.css'; ?>
  <link rel="stylesheet" href="css/news-admin.css?v=<?= is_file($news_admin_file) ? substr(md5_file($news_admin_file), 0, 12) : '1' ?>">
  <?php $assignment_picker_file = __DIR__ . '/../css/assignment-picker.css'; ?>
  <link rel="stylesheet" href="css/assignment-picker.css?v=<?= is_file($assignment_picker_file) ? substr(md5_file($assignment_picker_file), 0, 12) : '1' ?>">
  <style>:root{--primary:<?= e($brandColor) ?>;--primary-dark:<?= e($brandDark) ?>;--primary-soft:<?= e($brandSoft) ?>;--accent-soft:<?= e($accentSoft) ?>;--brand-on:<?= e($brandOn) ?>;--sidebar-active-ink:<?= e($sidebarActiveInk) ?>;--purple:<?= e($palette['accent']) ?>;--button-primary:<?= e($palette['button']) ?>;--button-primary-dark:<?= e($buttonDark) ?>;--button-on:<?= e($buttonOn) ?>;--bg:<?= e($palette['panel']) ?>}.app-body .btn-primary{background:var(--button-primary);color:var(--button-on)}.app-body .btn-primary:hover{background:var(--button-primary-dark)}</style>
  <script>window.CSRF_TOKEN = <?= json_encode(csrf_token()) ?>;</script>
  <script>window.APP_LOCALE = <?= json_encode(app_locale()) ?>;</script>
  <script>window.__APP_NAME__ = <?= json_encode(APP_NAME) ?>; window.__PAGE__ = <?= json_encode($page_title) ?>;</script>
  <script src="js/loading-screen.js?v=<?= substr(file_exists(__DIR__ . '/../js/loading-screen.js') ? md5_file(__DIR__ . '/../js/loading-screen.js') : '1', 0, 12) ?>" defer></script>
  <script defer src="js/i18n.js?v=<?= substr(file_exists(__DIR__ . '/../js/i18n.js') ? md5_file(__DIR__ . '/../js/i18n.js') : '1', 0, 12) ?>"></script>
</head>
<body class="<?= e($body_class) ?>">
  <div class="pm-loading-screen" id="pmLoadingScreen" data-intro-token="<?= e($introToken) ?>" role="status" aria-live="polite" aria-hidden="true">
    <div class="pm-loading-card">
      <div class="pm-loading-steps" aria-hidden="true"><span></span><span></span><span></span></div>
      <div class="pm-loading-mark" aria-hidden="true"><img src="assets/img/stepsup-consulting.png" alt=""></div>
      <div class="pm-loading-rule" aria-hidden="true"><span></span></div>
      <?php
      $pmLoadingCopy = [
          'en' => ['Preparing Performance Manager', 'An initiative by StepsUP Consulting LTD'],
          'es' => ['Preparando Performance Manager', 'Una iniciativa de StepsUP Consulting LTD'],
          'fr' => ['Préparation de Performance Manager', 'Une initiative de StepsUP Consulting LTD'],
      ];
      $pmLoadingText = $pmLoadingCopy[app_locale()] ?? $pmLoadingCopy['en'];
      ?>
      <strong data-i18n-skip data-pm-loading-title><?= e($pmLoadingText[0]) ?></strong>
      <span class="pm-loading-caption" data-i18n-skip data-pm-loading-caption><?= e($pmLoadingText[1]) ?></span>
    </div>
  </div>
