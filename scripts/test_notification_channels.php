<?php
/** Notification channel regression test; does not send email or require MySQL. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('APP_NAME', 'Performance Manager');
define('APP_URL', 'https://example.invalid/performance-manager');
define('MAIL_FROM', '');

final class Database {
    public static array $settings = [];
    public static array $notifications = [];
    public static function row($sql, $params = []) {
        if (str_contains($sql, 'FROM users')) return ['company_id' => 7, 'email' => 'employee@example.invalid'];
        return null;
    }
    public static function value($sql, $params = []) {
        return self::$settings[(string)($params[0] ?? '')] ?? null;
    }
    public static function execute($sql, $params = []) {
        if (str_contains($sql, 'INSERT INTO notifications')) self::$notifications[] = $params;
        return 1;
    }
}
require_once __DIR__ . '/../includes/functions.php';

if (!create_notification(9, 'Nueva tarea', 'Revisa tu trabajo.', 'bell') || count(Database::$notifications) !== 1) {
    throw new RuntimeException('The default in-app alert must be saved.');
}
Database::$settings['notify_7_9_in_app'] = '0';
Database::$settings['notify_7_9_email_enabled'] = '1';
if (create_notification(9, 'Nueva tarea', 'Revisa tu trabajo.', 'bell') || count(Database::$notifications) !== 1) {
    throw new RuntimeException('An unconfigured mail sender must not claim delivery.');
}
Database::$settings['notify_7_9_in_app'] = '1';
if (!create_notification(9, 'Nueva tarea', 'Revisa tu trabajo.', 'bell') || count(Database::$notifications) !== 2) {
    throw new RuntimeException('Mail failure must not block in-app delivery.');
}
echo "PASS: notification channel preferences and mail fallback\n";
