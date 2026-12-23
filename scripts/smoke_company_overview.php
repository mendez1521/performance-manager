<?php
/** Comprobación de lectura del panorama con una cuenta real de superadministrador. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/boot.php';
$admin = Database::row('SELECT * FROM users WHERE is_super_admin = 1 AND is_active = 1 ORDER BY id LIMIT 1');
$company = Database::row('SELECT id, name FROM companies ORDER BY id LIMIT 1');
if (!$admin || !$company) { echo "SKIP: no hay superadministrador o empresa de prueba\n"; exit; }
$_SESSION['user_id'] = (int)$admin['id'];
$GLOBALS['current_user'] = $admin;
$_GET['id'] = (int)$company['id'];
$_SERVER['REQUEST_METHOD'] = 'GET';
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});
ob_start();
try {
    require __DIR__ . '/../company-overview.php';
    $html = ob_get_clean();
    if (!str_contains($html, htmlspecialchars($company['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))
        || !str_contains($html, 'PANEL DEL PROVEEDOR · SOLO LECTURA')
        || !str_contains($html, 'Últimos entregables')) {
        throw new RuntimeException('El panorama no contiene los datos esperados.');
    }
    echo "PASS: panorama de empresa #{$company['id']} renderizado (" . strlen($html) . " bytes)\n";
} catch (Throwable $error) {
    if (ob_get_level()) ob_end_clean();
    fwrite(STDERR, 'FAIL: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
