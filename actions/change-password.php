<?php
require_once __DIR__ . '/../includes/boot.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
require_csrf();
$current = (string)($_POST['current_password'] ?? '');
$new = (string)($_POST['new_password'] ?? '');
$confirm = (string)($_POST['confirm_password'] ?? '');
$user = current_user();
if (!password_verify($current, (string)$user['password'])) {
    set_flash('error', 'La contraseña actual no es correcta.');
} elseif (strlen($new) < 8 || strlen($new) > 128) {
    set_flash('error', 'La nueva contraseña debe tener entre 8 y 128 caracteres.');
} elseif ($new !== $confirm) {
    set_flash('error', 'Las contraseñas nuevas no coinciden.');
} elseif (password_verify($new, (string)$user['password'])) {
    set_flash('error', 'Elige una contraseña diferente de la actual.');
} else {
    $hash = password_hash($new, PASSWORD_DEFAULT);
    Database::execute('UPDATE users SET password=?, must_change_password=0 WHERE id=?', [$hash, (int)$user['id']]);
    $_SESSION['auth_password_hash'] = $hash;
    audit('password.change', 'Cambio realizado por el titular de la cuenta');
    set_flash('success', 'Tu contraseña se actualizó correctamente.');
}
redirect('settings.php#seguridad');
