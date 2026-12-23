<?php
if (PHP_SAPI !== 'cli') exit;
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_attempts.php';
$db = Database::getInstance()->getPdo();
$sql = file_get_contents(__DIR__ . '/../database/migrations/2026-12-21-auth-attempts.sql');
$db->exec(str_replace('CREATE TABLE IF NOT EXISTS', 'CREATE TEMPORARY TABLE', $sql));
function verify_attempt($ok, $label) {
    if (!$ok) throw new RuntimeException($label);
    echo "OK $label\n";
}
$_SERVER['REMOTE_ADDR'] = '192.0.2.1';
$email = 'sample@example.invalid';
foreach (['login' => 5, 'forgot' => 3] as $action => $limit) {
    for ($i = 0; $i < $limit; $i++) {
        $_SESSION = [];
        verify_attempt(pm_attempt_wait($db, $action, $email) === 0, "$action slot $i");
    }
    $_SESSION = [];
    verify_attempt(pm_attempt_wait($db, $action, strtoupper($email)) > 0, "$action shared limit");
    verify_attempt(pm_attempt_wait($db, $action, 'other@example.invalid') === 0, "$action independent account");
}
pm_clear_login_attempts($db, $email);
verify_attempt(pm_attempt_wait($db, 'login', $email) === 0, 'login reset');
verify_attempt(pm_attempt_wait($db, 'forgot', $email) > 0, 'recovery unaffected');
$db->exec('UPDATE auth_attempt_windows SET expires_at = UNIX_TIMESTAMP()-1');
verify_attempt(pm_attempt_wait($db, 'forgot', $email) === 0, 'expiry');
$_SERVER['REMOTE_ADDR'] = '192.0.2.2';
for ($i = 0; $i < 60; $i++) {
    if (pm_attempt_wait($db, 'login', "$i@example.invalid") !== 0) throw new RuntimeException('early limit');
}
verify_attempt(pm_attempt_wait($db, 'login', $email) > 0, 'network limit');
$_SERVER['REMOTE_ADDR'] = '192.0.2.3';
verify_attempt(pm_attempt_wait($db, 'login', $email) === 0, 'network isolation');
