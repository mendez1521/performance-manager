<?php
/**
 * Configuración global de Performance Manager
 * Credenciales de base de datos y constantes de la aplicación.
 */

// ---- Base de datos (MariaDB / XAMPP) ----
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3306);
define('DB_NAME', 'performance_manager_dev');
define('DB_USER', 'pm_dev');
define('DB_PASS', '');

// ---- Aplicación ----
define('APP_NAME', 'Performance Manager');
define('APP_URL', getenv('PM_APP_URL') ?: 'http://localhost/performance-manager');
define('MAIL_FROM', getenv('PM_MAIL_FROM') ?: 'performance.notifications@steps-up.com');
// Correo de notificaciones. Deja SMTP_HOST vacío para usar mail() del hosting.
// Configura un remitente real autorizado por el servidor SMTP.
define('SMTP_HOST', getenv('PM_SMTP_HOST') ?: 'mail.steps-up.com');
define('SMTP_PORT', (int)(getenv('PM_SMTP_PORT') ?: 465));
define('SMTP_SECURITY', getenv('PM_SMTP_SECURITY') ?: 'ssl');
define('SMTP_USERNAME', getenv('PM_SMTP_USERNAME') ?: 'performance.notifications@steps-up.com');
define('SMTP_PASSWORD', getenv('PM_SMTP_PASSWORD') ?: '');


// Reporte de errores: en producción desactiva display_errors.
// Cambia a true solo durante desarrollo local.
define('APP_DEBUG', false);

if (APP_DEBUG) {
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', 0);
    ini_set('display_startup_errors', 0);
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);
}

// ---- PayPal (Checkout) ----
// MODO: 'sandbox' durante desarrollo/pruebas. Cambiar a 'live' al lanzar.
define('PAYPAL_MODE', 'sandbox');
// Credenciales de la aplicación REST (Dashboard de PayPal → Apps & Credentials).
// En sandbox usa tus credenciales de prueba; al lanzar, reemplaza por las reales.
define('PAYPAL_CLIENT_ID', '');
define('PAYPAL_CLIENT_SECRET', '');
define('PAYPAL_CURRENCY', 'USD');

// ---- SMS (notificaciones por celular al empleado) ----
// Proveedor: 'twilio' | '' (vacío = solo bitácora, no envía).
// Si dejas SMS_PROVIDER vacío, las notificaciones SMS se registran en la tabla
// `sms_log` (marcadas como no entregadas) sin recurrir a ninguna API.
define('SMS_PROVIDER', '');
define('SMS_TWILIO_SID', '');
define('SMS_TWILIO_TOKEN', '');
define('SMS_TWILIO_FROM', '');

// Zona horaria
date_default_timezone_set('America/Mexico_City');

// Sesión segura: cookie HttpOnly + SameSite, Secure solo si hay HTTPS,
// modo estricto (rechaza IDs de sesión no emitidos por el servidor).
if (!defined('SESSION_INITIALIZED')) {
    define('SESSION_INITIALIZED', true);
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    // Keep active users signed in across normal work sessions, including shared hosting.
    ini_set('session.gc_maxlifetime', '28800');
    // Other applications on shared hosting can clean the default session folder
    // using their shorter lifetime. Keep our sessions in a private folder.
    $sessionDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pm_sessions_' . substr(hash('sha256', __DIR__), 0, 16);
    if ((is_dir($sessionDir) || @mkdir($sessionDir, 0700, true)) && is_writable($sessionDir)) {
        session_save_path($sessionDir);
    }
    session_set_cookie_params([
        'lifetime' => 28800,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}
