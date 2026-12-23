<?php
require_once __DIR__ . '/../includes/boot.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('notifications.php');
require_csrf();

$id = (int)($_POST['id'] ?? 0);
$userId = (int)current_user()['id'];
$notification = $id > 0 ? Database::row('SELECT * FROM notifications WHERE id=? AND user_id=?', [$id, $userId]) : null;
if (!$notification) redirect('notifications.php');
Database::execute('UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?', [$id, $userId]);
redirect(notification_target($notification));
