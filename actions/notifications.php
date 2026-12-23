<?php
/**
 * Marca como leídas las notificaciones del usuario actual.
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('notifications.php');
}
require_csrf();

$user = $GLOBALS['current_user'];
$uid  = (int)$user['id'];

Database::execute('UPDATE notifications SET is_read = 1 WHERE user_id = ?', [$uid]);

audit('notifications.mark_read', '#' . $uid);
set_flash('success', 'Notificaciones marcadas como leídas.');
redirect('notifications.php');
