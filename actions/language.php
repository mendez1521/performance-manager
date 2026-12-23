<?php
require_once __DIR__ . '/../includes/boot.php';
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok' => false]); exit; }
if (!csrf_verify()) { http_response_code(403); echo json_encode(['ok' => false, 'message' => pm_system_label('Sesión caducada.')]); exit; }
$locale = (string)($_POST['locale'] ?? '');
if (!in_array($locale, ['es', 'en', 'fr'], true)) { http_response_code(422); echo json_encode(['ok' => false]); exit; }
$user = current_user();
if ($user && !empty($user['is_active'])) {
    set_setting('user_locale_' . (int)$user['id'], $locale);
} elseif (($_POST['preference_only'] ?? '') === '1') {
    http_response_code(401);
    echo json_encode(['ok'=>false]);
    exit;
} else setcookie('pm_language_v3', $locale, [
    'expires' => time() + 365 * 86400, 'path' => '/',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'),
    'httponly' => false, 'samesite' => 'Lax'
]);
echo json_encode(['ok' => true, 'locale' => $locale]);
