<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

// Pruebas sin conexión a la base de datos ni escrituras en uploads.
final class Database {
    public static array $tokens = [];
    public static string $lastSql = '';
    public static function row($sql, $params) {
        self::$lastSql = $sql;
        foreach ($params as $token) {
            if (isset(self::$tokens[$token])) return self::$tokens[$token];
        }
        return null;
    }
}
require_once __DIR__ . '/../includes/password_resets.php';
require_once __DIR__ . '/../includes/uploads.php';
function verify_change($condition, $label) {
    if (!$condition) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
$token = str_repeat('a', 64);
$hash = pm_reset_token_hash($token);
verify_change($hash !== $token && str_starts_with($hash, 'sha256:'), 'New tokens are hashed');
Database::$tokens = [$hash => ['id' => 1]];
verify_change(pm_find_password_reset($token, true)['id'] === 1 && str_contains(Database::$lastSql, 'FOR UPDATE'), 'Hashed token can be locked');
verify_change(pm_find_password_reset($hash) === null, 'Stored hash cannot be used as a link');
Database::$tokens = [$token => ['id' => 2]];
verify_change(pm_find_password_reset($token)['id'] === 2, 'Legacy token remains valid');
verify_change(pm_find_password_reset('invalid') === null, 'Invalid token rejected');
verify_change(upload_mime_allowed('png', 'image/png') && !upload_mime_allowed('png', ''), 'MIME allowlist rejects missing type');
$_FILES['test'] = ['error' => UPLOAD_ERR_OK, 'size' => 1, 'name' => 'test.png', 'tmp_name' => __DIR__ . '/nonexistent-upload'];
foreach (['save_deliverable_upload', 'save_chat_upload', 'save_news_image_upload', 'save_team_photo_upload'] as $upload) {
    $result = $upload('test');
    verify_change(!$result['ok'] && str_contains($result['error'], 'contenido'), "$upload rejects undetectable MIME");
}
