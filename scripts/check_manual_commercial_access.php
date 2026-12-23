<?php
/** Read-only rendering checks for external commercial agreements. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$route = $argv[1] ?? '';
if (in_array($route, ['actions/subscription.php', 'actions/payment_methods.php'], true)) {
    $_SERVER['REQUEST_METHOD'] = $argv[2] ?? 'POST';
    $_POST = ['action' => 'save_paypal', 'plan_id' => 1];
    $_GET = ['paypal_success' => '1'];
    ob_start();
    register_shutdown_function(function () use ($route) {
        ob_end_clean();
        if (http_response_code() !== 410) { fwrite(STDERR, "FAIL: retired route remains active\n"); exit(1); }
        echo "PASS: $route returns HTTP 410\n";
    });
    require __DIR__ . '/../' . $route;
    exit;
}
require_once __DIR__ . '/../includes/boot.php';
$page = $argv[1] ?? '';
if (!in_array($page, ['settings.php', 'saas-admin.php'], true)) exit(2);
$user = Database::row('SELECT * FROM users WHERE is_super_admin = 1 AND is_active = 1 ORDER BY id LIMIT 1');
if (!$user) { fwrite(STDERR, "No active provider account available\n"); exit(1); }
$_SESSION['user_id'] = (int)$user['id'];
$GLOBALS['current_user'] = $user;
$_SERVER['REQUEST_METHOD'] = 'GET';
set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});
ob_start();
try {
    require __DIR__ . '/../' . $page;
    $html = ob_get_clean();
    foreach (['Métodos de pago', 'sec-pagos', 'Cobrado (registro manual)', 'pmModal'] as $removed) {
        if (str_contains($html, $removed)) throw new RuntimeException('Payment UI remains: ' . $removed);
    }
    $expected = $page === 'settings.php' ? 'Metodología de puntaje' : 'suspender por falta de pago o reactivar';
    if (!str_contains($html, $expected)) throw new RuntimeException('Expected functionality missing');
    echo "PASS: $page, payment UI removed and retained functionality present\n";
} catch (Throwable $e) {
    if (ob_get_level()) ob_end_clean();
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
