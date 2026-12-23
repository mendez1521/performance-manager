<?php
/**
 * Arranque comÃºn: configuraciÃ³n, DB, helpers y usuario actual.
 */
require_once __DIR__ . '/../config/config.php';

// Headers de seguridad (antes de cualquier salida).
$boot_is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/html; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header("Permissions-Policy: geolocation=(), microphone=(), camera=()");
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https: http:; font-src 'self' data:; connect-src 'self'; object-src 'none'; frame-src 'self'; base-uri 'self'; form-action 'self'");
    if ($boot_is_https) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/report_images.php';
require_once __DIR__ . '/access_activity.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/i18n.php';
require_once __DIR__ . '/../partials/icons.php';

// Usuario actual disponible en toda la app
$GLOBALS['current_user'] = current_user();

// Antes del primer acceso solo se permite cambiar la clave o salir.
if (PHP_SAPI !== 'cli' && $GLOBALS['current_user']) {
    $pmEntry = realpath($_SERVER['SCRIPT_FILENAME'] ?? '');
    $pmAccount = $GLOBALS['current_user'];
    if ($pmEntry !== realpath(__DIR__.'/../actions/logout.php')) {
        if (isset($_SESSION['auth_password_hash']) && !hash_equals((string)$_SESSION['auth_password_hash'], (string)$pmAccount['password'])) {
            logout();
            redirect('login.php');
        }
        $pendingPassword = array_key_exists('must_change_password', $pmAccount)
            ? (!empty($pmAccount['must_change_password']) && (!empty($_SESSION['pm_password_check']) || $pmAccount['last_login_at'] === null))
            : $pmAccount['last_login_at'] === null;
        if ($pendingPassword && $pmEntry !== realpath(__DIR__.'/../first-password.php')) {
            redirect('first-password.php');
        }
    }
    unset($pmAccount, $pmEntry);
}

// Modo AJAX (navegaciÃ³n SPA): la pÃ¡gina devuelve solo el contenido de
// <main class="app-content"> en vez del layout completo.
define('AJAX_REQUEST', (($_GET['ajax'] ?? '') === '1'));
