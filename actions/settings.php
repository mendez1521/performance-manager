<?php
/**
 * Guarda el perfil del usuario actual (POST desde settings.php).
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();

$user = $GLOBALS['current_user'];
$uid  = (int)$user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $name  = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');

    if ($name === '' || $email === '') {
        set_flash('error', 'El nombre y el correo son obligatorios.');
        redirect('settings.php');
    }
    // Evitar que otro usuario use el mismo correo
    $exists = Database::row('SELECT id FROM users WHERE email = ? AND id != ?', [$email, $uid]);
    if ($exists) {
        set_flash('error', 'Ese correo ya está en uso por otro usuario.');
        redirect('settings.php');
    }

    try {
        Database::execute(
            'UPDATE users SET name = ?, email = ? WHERE id = ?',
            [$name, $email, $uid]
        );
        audit('profile.update', '#' . $uid);
        set_flash('success', 'Perfil actualizado correctamente.');
    } catch (Exception $e) {
        set_flash('error', 'No se pudo actualizar el perfil.');
    }
    redirect('settings.php');
}

redirect('settings.php');
