<?php
/** Comprueba la configuración. --send-to=correo envía un mensaje de prueba real. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$config = __DIR__ . '/../config/config.php';
if (!is_file($config)) {
    fwrite(STDERR, "Falta config/config.php. Copia config/config.example.php y configura el correo.\n");
    exit(1);
}
require_once $config;
require_once __DIR__ . '/../includes/notification_mail.php';
// La función de envío necesita la URL base de la aplicación.
if (!function_exists('base_url')) {
    function base_url($path = '') { return APP_URL . '/' . ltrim($path, '/'); }
}
if (!pm_notification_mail_ready()) {
    fwrite(STDERR, "Configura MAIL_FROM y el transporte. Para SMTP instala las dependencias con composer install.\n");
    exit(1);
}
$smtp = defined('SMTP_HOST') && trim((string)SMTP_HOST) !== '';
echo $smtp ? "Transporte SMTP configurado.\n" : "Transporte mail() del servidor configurado.\n";
$args = array_slice($argv, 1);
if (!$args) {
    echo "No se envió correo. Para una prueba real usa --send-to=correo@dominio.com.\n";
    exit(0);
}
if (count($args) !== 1 || !str_starts_with($args[0], '--send-to=')) {
    fwrite(STDERR, "Uso: php scripts/notification_mail_check.php [--send-to=correo]\n");
    exit(1);
}
$recipient = substr($args[0], strlen('--send-to='));
if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Correo de destino no válido.\n");
    exit(1);
}
if (!send_notification_email($recipient, 'Notification test', 'The Performance Manager email transport is working.')) {
    fwrite(STDERR, "El servidor no aceptó el mensaje. Revisa la configuración y los registros de PHP.\n");
    exit(1);
}
echo "El transporte aceptó el mensaje de prueba. Comprueba la bandeja de destino.\n";
