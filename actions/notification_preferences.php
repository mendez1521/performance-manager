<?php
require_once __DIR__ . '/../includes/boot.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('notifications.php');
require_csrf();

$userId = (int)current_user()['id'];
$companyId = current_company_id();
$prefix = 'notify_' . $companyId . '_' . $userId . '_';
set_setting($prefix . 'in_app', isset($_POST['in_app']) ? '1' : '0');
set_setting($prefix . 'email_enabled', isset($_POST['email_enabled']) ? '1' : '0');
set_setting($prefix . 'reminders', isset($_POST['reminders']) ? '1' : '0');
audit('notification.preferences', 'usuario #' . $userId);
set_flash('success', 'Preferencias de avisos guardadas.');
redirect('notifications.php');
